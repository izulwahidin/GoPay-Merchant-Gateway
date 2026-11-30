<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use GopayGateway\Domain\Tenant;
use GopayGateway\Http\Request;
use GopayGateway\Repository\TenantRepository;
use GopayGateway\Support\Config;

/** Browser session handling for the tenant dashboard. */
final class WebAuth
{
    public function __construct(
        private readonly Config $config,
        private readonly TenantRepository $tenants,
        private readonly bool $trustProxy = false,
    ) {
    }

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name('gopay_web');
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        if ($this->trustProxy && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
            $https = true;
        }
        session_set_cookie_params([
            'lifetime' => $this->config->int('web_session_ttl_seconds', 604800),
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $https,
        ]);
        session_start();

        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = random_token(24);
        }
        if (isset($_SESSION['login_at'])
            && time() - (int) $_SESSION['login_at'] > $this->config->int('web_session_ttl_seconds', 604800)) {
            $this->logout();
        }
    }

    public function tenant(): ?Tenant
    {
        $id = $_SESSION['tenant_id'] ?? null;
        if ($id === null) {
            return null;
        }

        return $this->tenants->find((int) $id);
    }

    public function login(Tenant $tenant): void
    {
        session_regenerate_id(true);
        $_SESSION['tenant_id'] = $tenant->id;
        $_SESSION['login_at'] = time();
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public function csrfToken(): string
    {
        return (string) ($_SESSION['csrf_token'] ?? '');
    }

    public function validCsrf(Request $request): bool
    {
        $sent = (string) ($request->input('_csrf') ?? $request->header('X-CSRF-Token'));
        $expected = $this->csrfToken();

        return $expected !== '' && $sent !== '' && hash_equals($expected, $sent);
    }

    /** @return array<string, mixed> flash messages consumed once */
    public function flash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);

        return is_array($flash) ? $flash : [];
    }

    /** @param array<string, mixed> $data */
    public function setFlash(array $data): void
    {
        $_SESSION['flash'] = $data;
    }
}
