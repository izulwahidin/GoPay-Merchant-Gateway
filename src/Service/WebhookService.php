<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use GopayGateway\Domain\Enums\DeliveryStatus;
use GopayGateway\Domain\Tenant;
use GopayGateway\Http\HttpClientInterface;
use GopayGateway\Repository\WebhookRepository;
use GopayGateway\Support\Config;
use RuntimeException;

/** Outbound webhook queue with HMAC signatures and exponential backoff. */
final class WebhookService
{
    private const BACKOFF_SECONDS = [60, 300, 900, 3600];

    private readonly WebhookUrlValidator $validator;

    public function __construct(
        private readonly Config $config,
        private readonly HttpClientInterface $http,
        private readonly WebhookRepository $repository,
        private readonly ActivityLogger $logger,
        ?WebhookUrlValidator $validator = null,
    ) {
        $this->validator = $validator ?? new WebhookUrlValidator();
    }

    /** @param array<string, mixed> $payload */
    public function queue(Tenant $tenant, string $event, array $payload): ?array
    {
        if (!$tenant->hasWebhook()) {
            return null;
        }

        $delivery = $this->repository->enqueue(
            $tenant->id,
            $event,
            $payload,
            (string) $tenant->webhookUrl,
            (string) ($tenant->webhookSecret ?? '')
        );
        $this->logger->info($tenant->id, "Webhook {$event} dimasukkan ke antrean");

        return $delivery;
    }

    /**
     * Deliver one pending webhook. True = delivered, false = retry later.
     *
     * @param array<string, mixed> $delivery
     */
    public function deliver(array $delivery): bool
    {
        $id = (int) $delivery['id'];
        $tenantId = (int) $delivery['tenant_id'];
        $payload = (string) $delivery['payload'];
        $url = (string) $delivery['url'];
        $event = (string) $delivery['event'];
        $attempts = (int) $delivery['attempts'] + 1;
        $maxAttempts = $this->config->int('webhook_max_attempts', 5);

        try {
            // Re-validate at delivery time to reduce DNS-rebinding exposure.
            $this->validator->validate($url);
            $timestamp = time();
            // Redirects are disabled: a public URL must not be able to bounce
            // the request into the internal network after validation.
            $response = $this->http->postRaw(
                $url,
                $payload,
                $this->headers($delivery, $payload, $event, $timestamp),
                $this->config->int('webhook_timeout_seconds', 10),
                false
            );
            $ok = $response->ok();
            $error = $ok ? null : $response->errorSummary();
            $statusCode = $response->status;
        } catch (\Throwable $exception) {
            $ok = false;
            $error = $exception->getMessage();
            $statusCode = null;
        }

        if ($ok) {
            $this->repository->update($id, [
                'status' => DeliveryStatus::Success->value,
                'attempts' => $attempts,
                'response_code' => $statusCode,
                'last_error' => null,
                'next_attempt_at' => now_utc(),
            ]);
            $this->logger->success($tenantId, "Webhook {$event} terkirim (HTTP {$statusCode})");

            return true;
        }

        $exhausted = $attempts >= $maxAttempts;
        $delay = self::BACKOFF_SECONDS[min($attempts - 1, count(self::BACKOFF_SECONDS) - 1)];
        $this->repository->update($id, [
            'status' => $exhausted ? DeliveryStatus::Failed->value : DeliveryStatus::Pending->value,
            'attempts' => $attempts,
            'response_code' => $statusCode,
            'last_error' => mb_substr((string) $error, 0, 500),
            'next_attempt_at' => gmdate('Y-m-d\TH:i:s\Z', time() + ($exhausted ? 0 : $delay)),
        ]);
        $this->logger->warning($tenantId, "Webhook {$event} gagal (attempt {$attempts}): {$error}");

        return false;
    }

    /** @return array{sent: int, failed: int} */
    public function processDue(int $limit = 50): array
    {
        $sent = 0;
        $failed = 0;
        foreach ($this->repository->due($limit) as $delivery) {
            if ($this->deliver($delivery)) {
                $sent++;
            } else {
                $failed++;
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /** Send a test event immediately using the tenant's current webhook config. */
    public function test(Tenant $tenant): bool
    {
        if (!$tenant->hasWebhook()) {
            throw new RuntimeException('Webhook belum dikonfigurasi untuk tenant ini');
        }

        $payload = json_encode([
            'event' => 'webhook.test',
            'tenant_id' => $tenant->id,
            'message' => 'Webhook test dari GoPay Merchant Gateway',
            'sent_at' => now_utc(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $this->validator->validate((string) $tenant->webhookUrl);
        $timestamp = time();
        $response = $this->http->postRaw(
            (string) $tenant->webhookUrl,
            $payload,
            $this->headers([
                'id' => 'test',
                'webhook_secret' => $tenant->webhookSecret,
            ], $payload, 'webhook.test', $timestamp),
            $this->config->int('webhook_timeout_seconds', 10),
            false
        );

        if (!$response->ok()) {
            throw new RuntimeException('Webhook test gagal: ' . $response->errorSummary());
        }

        return true;
    }

    /**
     * @param array<string, mixed> $delivery
     * @return array<string, string>
     */
    private function headers(array $delivery, string $payload, string $event, int $timestamp): array
    {
        $secret = (string) ($delivery['webhook_secret'] ?? '');
        // Timestamp is part of the signed material so a captured delivery
        // cannot be replayed indefinitely.
        $signed = $timestamp . '.' . $payload;

        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'GopayGateway-Webhook/1.0',
            'X-Gopay-Event' => $event,
            'X-Gopay-Delivery' => (string) ($delivery['id'] ?? ''),
            'X-Gopay-Timestamp' => (string) $timestamp,
            'X-Gopay-Signature' => 'sha256=' . hash_hmac('sha256', $signed, $secret),
        ];
    }
}
