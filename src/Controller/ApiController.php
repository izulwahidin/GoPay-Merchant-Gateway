<?php

declare(strict_types=1);

namespace GopayGateway\Controller;

use DateTimeImmutable;
use GopayGateway\App;
use GopayGateway\Domain\Enums\PaymentStatus;
use GopayGateway\Domain\Tenant;
use GopayGateway\Http\HttpException;
use GopayGateway\Http\Request;
use GopayGateway\Http\Response;
use Throwable;

final class ApiController
{
    public function __construct(private readonly App $app)
    {
    }

    public function health(): Response
    {
        return Response::json([
            'status' => 'OK',
            'service' => $this->app->config->string('name', 'GoPay Merchant Gateway'),
            'timestamp' => now_utc(),
        ]);
    }

    public function apiHealth(): Response
    {
        return Response::json([
            'success' => true,
            'message' => 'Layanan API GoPay Berfungsi Normal',
            'timestamp' => now_utc(),
        ]);
    }

    public function tokenStatus(Request $request): Response
    {
        $tenant = $this->authenticate($request);
        $session = $this->app->sessions->get($tenant);
        if ($session === null) {
            return Response::json([
                'success' => false,
                'data' => [
                    'token_status' => 'invalid',
                    'message' => 'Sesi belum dikonfigurasi. Login OTP lewat menu Login.',
                ],
            ]);
        }

        try {
            $this->app->sessions->ensureValid($tenant);

            return Response::json([
                'success' => true,
                'data' => [
                    'token_status' => 'valid',
                    'message' => 'Token dan Sesi GoPay Merchant Aktif',
                    'expires_at' => $session->expiresAt->format(DATE_ATOM),
                ],
            ]);
        } catch (Throwable $exception) {
            return Response::json([
                'success' => false,
                'data' => [
                    'token_status' => 'invalid',
                    'message' => $exception->getMessage(),
                ],
            ]);
        }
    }

    public function createQris(Request $request): Response
    {
        $tenant = $this->authenticate($request);
        $amount = (int) $request->input('amount', 0);
        if ($amount <= 0) {
            throw HttpException::badRequest('Nominal pembayaran tidak valid (gunakan ?amount=...)');
        }

        $payment = $this->app->paymentService->createQris($tenant, $amount, $this->app->qris);

        $ttlSeconds = $payment->expiresAt->getTimestamp() - $payment->createdAt->getTimestamp();

        return Response::json([
            'success' => true,
            'data' => [
                'qris_id' => $payment->qrisId,
                'trx_id' => $payment->trxId,
                'qris_url' => $request->baseUrl() . '/qr/' . $payment->qrisId,
                'qris_code' => $payment->qrisCode,
                'amount' => $payment->amount,
                'expires_at' => $payment->expiresAt->format(DATE_ATOM),
                'expires_in' => $ttlSeconds % 60 === 0
                    ? intdiv($ttlSeconds, 60) . ' menit'
                    : $ttlSeconds . ' detik',
            ],
        ]);
    }

    public function checkPayment(Request $request): Response
    {
        $tenant = $this->authenticate($request);
        $amount = (int) $request->input('amount', 0);
        if ($amount <= 0) {
            throw HttpException::badRequest('Nominal pembayaran tidak valid');
        }
        $scope = (string) ($request->input('trx_id') ?? $request->input('qris_id') ?? '');
        if ($scope !== '') {
            $scoped = $this->app->payments->findByTrxId($scope) ?? $this->app->payments->find($scope);
            if ($scoped !== null
                && $scoped->tenantId === $tenant->id
                && ($scoped->isExpired() || $scoped->status !== PaymentStatus::Pending)
            ) {
                return Response::json([
                    'success' => false,
                    'paid' => false,
                    'message' => 'QRIS sudah kedaluwarsa atau sudah diproses.',
                ], 410);
            }
        }

        try {
            $matched = $this->app->paymentService->verify(
                $tenant,
                $amount,
                $request->input('startTime') ?? $request->input('start_time'),
                $scope,
                $request->userAgent()
            );
        } catch (Throwable $exception) {
            $this->app->logger->error($tenant->id, 'Gagal periksa pembayaran: ' . $exception->getMessage());

            return Response::json([
                'success' => false,
                'message' => 'Gagal mengambil data transaksi dari API GoPay',
                'error' => $exception->getMessage(),
            ], 500);
        }

        if ($matched !== null) {
            return Response::json(['success' => true, 'paid' => true, 'transaction' => $matched]);
        }

        return Response::json([
            'success' => true,
            'paid' => false,
            'message' => 'Pembayaran belum ditemukan atau sudah pernah diklaim',
        ]);
    }

    public function transactions(Request $request): Response
    {
        $tenant = $this->authenticate($request);
        $startTime = $request->input('startTime') ?? $request->input('start_time');
        $endTime = $request->input('endTime') ?? $request->input('end_time');
        $pageSize = (int) ($request->input('pageSize') ?? $this->app->config->int('page_size', 20));

        return $this->transactionsResponse($tenant, $startTime, $endTime, $pageSize, $request->userAgent());
    }

    public function transactionsAll(Request $request): Response
    {
        $tenant = $this->authenticate($request);
        $start = new DateTimeImmutable(gmdate('Y-m-01'), new \DateTimeZone('UTC'));

        return $this->transactionsResponse($tenant, $start->getTimestamp(), null, 100, $request->userAgent());
    }

    private function transactionsResponse(
        Tenant $tenant,
        mixed $startTime,
        mixed $endTime,
        int $pageSize,
        string $userAgent,
    ): Response {
        $data = $this->app->paymentService->transactions($tenant, $startTime, $endTime, $pageSize, $userAgent);

        return Response::json([
            'success' => true,
            'total_amount' => (string) array_sum(array_column($data, 'amount')),
            'data' => ['transactions' => $data],
        ]);
    }

    public function logs(Request $request): Response
    {
        $tenant = $this->authenticate($request);

        return Response::json([
            'success' => true,
            'logs' => $this->app->logs->latest($tenant->id, $this->app->config->int('log_limit', 200)),
        ]);
    }

    private function authenticate(Request $request): Tenant
    {
        $key = $request->apiKey();
        if ($key === null) {
            throw HttpException::unauthorized('Autentikasi Gagal: API Key dibutuhkan');
        }
        $tenant = $this->app->tenants->findByApiKeyHash(hash('sha256', $key));
        if ($tenant === null || !$tenant->isActive()) {
            throw HttpException::unauthorized('Autentikasi Gagal: API Key tidak valid');
        }

        return $tenant;
    }
}
