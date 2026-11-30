<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use GopayGateway\Domain\GopaySession;
use GopayGateway\Domain\Tenant;
use GopayGateway\Repository\SessionRepository;
use GopayGateway\Support\Config;
use RuntimeException;

/** Owns token lifecycle: lookup, automatic refresh and header construction. */
final class SessionService
{
    public function __construct(
        private readonly Config $config,
        private readonly SessionRepository $sessions,
        private readonly GobizService $gobiz,
        private readonly ActivityLogger $logger,
    ) {
    }

    public function get(Tenant $tenant): ?GopaySession
    {
        return $this->sessions->find($tenant->id);
    }

    /** @param array<string, mixed> $tokens */
    public function store(Tenant $tenant, string $phone, array $tokens, array $merchant = []): GopaySession
    {
        $cookie = 'access_token=' . $tokens['access_token']
            . '; refresh_token=' . ($tokens['refresh_token'] ?? '')
            . '; auth_method=goid';

        $session = $this->sessions->save($tenant->id, [
            'phone_number' => $phone,
            'merchant_id' => $merchant['id'] ?? $tenant->merchantId,
            'outlet_name' => $merchant['name'] ?? $tenant->outletName,
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? '',
            'cookie' => $cookie,
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + $this->config->int('token_ttl_seconds', 86400)),
        ]);

        $this->logger->info($tenant->id, 'Sesi GoPay tersimpan untuk tenant ' . $tenant->name);

        return $session;
    }

    /** Return a token that is guaranteed valid, refreshing it when necessary. */
    public function ensureValid(Tenant $tenant): GopaySession
    {
        $session = $this->sessions->find($tenant->id);
        if ($session === null) {
            throw new RuntimeException('Sesi GoPay belum ada. Silakan login OTP melalui menu Login.');
        }

        if (!$session->isExpiring($this->config->int('token_refresh_threshold_seconds', 300))) {
            return $session;
        }

        return $this->refresh($tenant, $session);
    }

    public function refresh(Tenant $tenant, ?GopaySession $session = null): GopaySession
    {
        $session ??= $this->sessions->find($tenant->id);
        if ($session === null || $session->refreshToken === '') {
            throw new RuntimeException('Refresh token tidak tersedia. Silakan login OTP ulang.');
        }

        $this->logger->info($tenant->id, 'Memperbarui token GoPay yang hampir kedaluwarsa');
        $tokens = $this->gobiz->refreshTokens($session->refreshToken, $session->phoneNumber);
        $refreshed = $this->store($tenant, $session->phoneNumber, $tokens, [
            'id' => $session->merchantId,
            'name' => $session->outletName,
        ]);
        $this->logger->success($tenant->id, 'Auto-refresh token berhasil');

        return $refreshed;
    }

    /** @return array<string, string> */
    public function headers(Tenant $tenant, string $userAgent = ''): array
    {
        $session = $this->ensureValid($tenant);

        return $this->gobiz->apiHeaders($session->accessToken, $session->cookie, $userAgent);
    }

    public function invalidate(Tenant $tenant): void
    {
        $this->sessions->delete($tenant->id);
        $this->logger->warning($tenant->id, 'Sesi GoPay dihapus');
    }
}
