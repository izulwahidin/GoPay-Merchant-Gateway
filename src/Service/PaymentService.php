<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use DateTimeImmutable;
use GopayGateway\Domain\Enums\PaymentStatus;
use GopayGateway\Domain\Payment;
use GopayGateway\Domain\Tenant;
use GopayGateway\Http\HttpClientInterface;
use GopayGateway\Http\HttpResult;
use GopayGateway\Repository\ClaimRepository;
use GopayGateway\Repository\PaymentRepository;
use GopayGateway\Repository\TenantRepository;
use GopayGateway\Support\Config;
use RuntimeException;

/** QRIS creation, GoPay transaction lookup and anti-double-claim logic. */
final class PaymentService
{
    private const VERIFY_STATUSES = 'SETTLEMENT,CAPTURE';
    private const HISTORY_STATUSES = 'SETTLEMENT,CAPTURE,REFUND,PARTIAL_REFUND';
    private const PAYMENT_TYPES = 'QRIS,GOPAY,OFFLINE_CREDIT_CARD,OFFLINE_DEBIT_CARD,CREDIT_CARD';

    public function __construct(
        private readonly Config $config,
        private readonly HttpClientInterface $http,
        private readonly TenantRepository $tenants,
        private readonly SessionService $sessions,
        private readonly PaymentRepository $payments,
        private readonly ClaimRepository $claims,
        private readonly WebhookService $webhooks,
        private readonly ActivityLogger $logger,
    ) {
    }

    /** Create and persist a new dynamic QRIS payment for a tenant. */
    public function createQris(Tenant $tenant, int $amount, QrisService $qris): Payment
    {
        $qrisId = strtolower(random_token(9));
        $trxId = 'TRX-' . strtoupper(random_token(6));
        // Pertahankan tag 62 persis seperti QRIS statis merchant. Menambahkan
        // referensi buatan bisa ditolak oleh risk engine acquirer.
        $code = $qris->generateDynamic($tenant->qrisStatic, $amount);
        $now = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $ttl = $tenant->qrisTtl($this->config->int('qris_ttl_seconds', 300));

        $payment = $this->payments->create([
            'tenant_id' => $tenant->id,
            'qris_id' => $qrisId,
            'trx_id' => $trxId,
            'amount' => $amount,
            'qris_code' => $code,
            'created_at' => $now->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify("+{$ttl} seconds")->format('Y-m-d\TH:i:s\Z'),
        ]);

        $this->logger->info($tenant->id, "QRIS dibuat | TRX-ID: {$payment->trxId} | Nominal: Rp {$amount}");

        return $payment;
    }

    /**
     * Find a matching GoPay transaction and claim it exactly once per tenant.
     * A re-check from the same scope returns the already-claimed transaction.
     *
     * @return array<string, mixed>|null
     */
    public function verify(
        Tenant $tenant,
        int $amount,
        mixed $startTime,
        string $scopeId,
        string $userAgent = '',
        ?int $paymentId = null,
        bool $allowExpired = false,
    ): ?array {
        if ($paymentId !== null) {
            $target = $this->payments->findById($paymentId);
            if ($target === null
                || (!$allowExpired && $target->isExpired())
                || $target->status !== PaymentStatus::Pending
            ) {
                $this->logger->info(
                    $tenant->id,
                    "Klaim ditolak: payment #{$paymentId} tidak aktif/kedaluwarsa"
                );

                return null;
            }
        }

        $from = $this->parseStartTime($startTime);
        $to = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $raw = $this->fetchTransactionsWithRetry($tenant, $from, $to, 20, $userAgent, self::VERIFY_STATUSES);

        foreach ($raw as $transaction) {
            if (!is_array($transaction)) {
                continue;
            }
            $txAmount = $this->transactionAmount($transaction);
            $txTimestamp = $this->transactionTimestamp($transaction);
            $txId = $this->transactionId($transaction);
            $txStatus = strtolower((string) ($transaction['transaction_status'] ?? $transaction['status'] ?? ''));

            // Only settled/captured money counts as a payment. Refunds,
            // cancellations and zero/negative amounts must never be claimed.
            if ($txStatus !== '' && !in_array($txStatus, ['settlement', 'capture', 'success', 'paid'], true)) {
                $this->logger->info($tenant->id, "TRX {$txId} dilewati (status {$txStatus})");
                continue;
            }
            if ($txAmount <= 0) {
                continue;
            }

            if ($txAmount !== $amount || $txTimestamp === null || $txTimestamp < $from->getTimestamp()) {
                continue;
            }

            $claim = $this->claims->find($tenant->id, $txId);
            if ($claim === null) {
                $formatted = $this->formatTransaction($transaction, $txId, $txAmount);
                $this->claims->claim($tenant->id, $txId, $scopeId, $paymentId, $formatted);
                $this->logger->info($tenant->id, "TRX {$txId} diklaim oleh scope {$scopeId}");
                if ($paymentId !== null) {
                    $this->markPaid($tenant, $paymentId, $formatted);
                }

                return $formatted;
            }

            if ((string) ($claim['scope_id'] ?? '') === $scopeId) {
                $claimed = json_decode((string) ($claim['transaction_json'] ?? '{}'), true);

                return is_array($claimed) ? $claimed : $this->formatTransaction($transaction, $txId, $txAmount);
            }

            $this->logger->info($tenant->id, "TRX {$txId} sudah diklaim scope lain, dilewati");
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function transactions(Tenant $tenant, mixed $startTime, mixed $endTime, int $pageSize, string $userAgent = ''): array
    {
        $from = $this->parseStartTime($startTime);
        $to = $endTime === null
            ? new DateTimeImmutable('now', new \DateTimeZone('UTC'))
            : ($this->parseUnix($endTime) ?? new DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $size = max(1, min(100, $pageSize));
        $raw = $this->fetchTransactionsWithRetry($tenant, $from, $to, $size, $userAgent, self::HISTORY_STATUSES);

        $formatted = [];
        foreach ($raw as $transaction) {
            if (!is_array($transaction)) {
                continue;
            }
            $formatted[] = [
                'amount' => $this->transactionAmount($transaction),
                'status' => strtolower((string) ($transaction['transaction_status'] ?? 'success')),
                'time' => $transaction['transaction_time'] ?? $transaction['settlement_time'] ?? null,
                'issuer' => $transaction['qris_provider_aspi_issuer'] ?? 'GoPay / Bank',
                'order_id' => $transaction['order_id'] ?? null,
                'transaction_id' => $transaction['id'] ?? null,
            ];
        }

        return $formatted;
    }

    /**
     * Cron helper: verify recent pending payments so a paid QR still gets
     * confirmed even when the buyer closes the checkout page early.
     *
     * @return array{checked: int, paid: int, errors: int}
     */
    public function verifyPending(int $limit = 20, int $withinMinutes = 30): array
    {
        $result = ['checked' => 0, 'paid' => 0, 'errors' => 0];
        foreach ($this->payments->pendingRecent($limit, $withinMinutes) as $payment) {
            $tenant = $this->tenants->find($payment->tenantId);
            if ($tenant === null) {
                continue;
            }
            $result['checked']++;
            try {
                $matched = $this->verify(
                    $tenant,
                    $payment->amount,
                    $payment->createdAt->format(DATE_ATOM),
                    $payment->trxId,
                    'GopayGateway-Cron/1.0',
                    $payment->id,
                    true
                );
                if ($matched !== null) {
                    $result['paid']++;
                }
            } catch (\Throwable $exception) {
                $result['errors']++;
                $this->logger->warning(
                    $tenant->id,
                    'Gagal verifikasi pembayaran saat cron: ' . $exception->getMessage()
                );
            }
        }

        return $result;
    }

    /** Mark a payment paid, persist the transaction and queue its webhook. */
    public function markPaid(Tenant $tenant, int $paymentId, array $transaction): void
    {
        $payment = $this->payments->findById($paymentId);
        if ($payment === null || $payment->tenantId !== $tenant->id) {
            return;
        }

        if (!$this->payments->markPaid($payment->qrisId, $transaction)) {
            return;
        }

        $this->logger->success($tenant->id, "Pembayaran QRIS {$payment->qrisId} lunas untuk Rp {$payment->amount}");
        $this->webhooks->queue($tenant, 'payment.paid', [
            'event' => 'payment.paid',
            'tenant_id' => $tenant->id,
            'qris_id' => $payment->qrisId,
            'trx_id' => $payment->trxId,
            'amount' => $payment->amount,
            'status' => PaymentStatus::Paid->value,
            'transaction' => $transaction,
            'paid_at' => now_utc(),
        ]);
    }

    /** Mark a pending payment as expired and queue its webhook. */
    public function expire(Tenant $tenant, Payment $payment): void
    {
        if (!$this->payments->markExpired($payment->qrisId)) {
            return;
        }

        $this->logger->info($tenant->id, "QRIS {$payment->qrisId} kedaluwarsa");
        $this->webhooks->queue($tenant, 'payment.expired', [
            'event' => 'payment.expired',
            'tenant_id' => $tenant->id,
            'qris_id' => $payment->qrisId,
            'trx_id' => $payment->trxId,
            'amount' => $payment->amount,
            'status' => PaymentStatus::Expired->value,
            'expired_at' => now_utc(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function fetchTransactionsWithRetry(
        Tenant $tenant,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $size,
        string $userAgent,
        string $statuses,
    ): array
    {
        $headers = $this->sessions->headers($tenant, $userAgent);
        $response = $this->request($headers, $tenant->merchantId, $from, $to, $size, $statuses);

        if ($response->status === 401) {
            $this->logger->warning($tenant->id, 'Sesi expired (401), mencoba auto-refresh');
            $this->sessions->refresh($tenant);
            $headers = $this->sessions->headers($tenant, $userAgent);
            $response = $this->request($headers, $tenant->merchantId, $from, $to, $size, $statuses);
        }

        if (!$response->ok()) {
            throw new RuntimeException('Gagal mengambil transaksi dari GoPay: ' . $response->errorSummary());
        }

        $data = $response->json();
        $transactions = $data['transactions'] ?? $data['data']['transactions'] ?? $data['data'] ?? [];

        return is_array($transactions) ? $transactions : [];
    }

    /**
     * @param array<string, string> $headers
     */
    private function request(
        array $headers,
        string $merchantId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $size,
        string $statuses,
    ): HttpResult {
        $query = http_build_query([
            'from' => 0,
            'size' => $size,
            'statuses' => $statuses,
            'payment_types' => self::PAYMENT_TYPES,
            'start_time' => $from->format('Y-m-d\TH:i:s\Z'),
            'end_time' => $to->format('Y-m-d\TH:i:s\Z'),
            'merchant_ids' => $merchantId,
        ], '', '&', PHP_QUERY_RFC3986);

        return $this->http->get(
            $this->config->string('gobiz.transactions') . '?' . $query,
            $headers + [
                'Accept' => 'application/json, text/plain, */*',
                'Content-Type' => 'application/json',
            ],
            10
        );
    }

    private function parseStartTime(mixed $value): DateTimeImmutable
    {
        $default = new DateTimeImmutable('-24 hours', new \DateTimeZone('UTC'));
        if ($value === null || $value === '') {
            return $default;
        }

        if (is_numeric($value)) {
            $parsed = $this->parseUnix($value);

            return $parsed ?? $default;
        }

        try {
            return new DateTimeImmutable((string) $value);
        } catch (\Throwable) {
            return $default;
        }
    }

    private function parseUnix(mixed $value): ?DateTimeImmutable
    {
        if (!is_numeric($value)) {
            return null;
        }
        $seconds = (int) $value;
        if ($seconds > 100000000000) {
            $seconds = intdiv($seconds, 1000);
        }

        try {
            return (new DateTimeImmutable('@' . $seconds));
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $transaction */
    private function transactionAmount(array $transaction): int
    {
        $amount = $transaction['gross_amount']
            ?? $transaction['real_gross_amount']
            ?? $transaction['amount']['value']
            ?? $transaction['amount']
            ?? 0;
        $divisor = max(1, $this->config->int('gopay_amount_divisor', 100));

        return intdiv((int) $amount, $divisor);
    }

    /** @param array<string, mixed> $transaction */
    private function transactionTimestamp(array $transaction): ?int
    {
        $value = $transaction['transaction_time']
            ?? $transaction['created_at']
            ?? $transaction['settlement_time']
            ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable((string) $value))->getTimestamp();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $transaction */
    private function transactionId(array $transaction): string
    {
        return (string) ($transaction['id'] ?? $transaction['order_id'] ?? $transaction['wallstreet_transaction_id'] ?? '');
    }

    /** @param array<string, mixed> $transaction @return array<string, mixed> */
    private function formatTransaction(array $transaction, string $txId, int $amount): array
    {
        return [
            'transaction_id' => $txId,
            'order_id' => $transaction['order_id'] ?? null,
            'amount' => $amount,
            'payer_issuer' => $transaction['qris_provider_aspi_issuer'] ?? 'GoPay / Bank',
            'payment_type' => $transaction['payment_type'] ?? $transaction['transaction_source'] ?? 'GOPAY_INSTORE',
            'transaction_time' => $transaction['transaction_time'] ?? $transaction['settlement_time'] ?? null,
            'status' => strtolower((string) ($transaction['transaction_status'] ?? $transaction['status'] ?? 'settlement')),
        ];
    }
}
