<?php

declare(strict_types=1);

namespace GopayGateway\View;

use GopayGateway\Service\WebAuth;

/** Minimal server-side template renderer with a shared layout. */
final class View
{
    public function __construct(private readonly WebAuth $auth)
    {
    }

    /**
     * Render a self-contained template (e.g. the QR checkout page) without
     * wrapping it in the dashboard layout.
     *
     * @param array<string, mixed> $data
     */
    public function renderStandalone(string $template, array $data = []): string
    {
        return $this->capture($template, $data);
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], string $title = ''): string
    {
        $data['title'] = 'Wahidin Solutions Hub · ' . ($title !== '' ? $title : 'GoPay Merchant Gateway');
        $data['auth'] = $this->auth;
        $data['tenant'] = $this->auth->tenant();
        $data['flash'] = $this->auth->flash();
        $data['csrf'] = $this->auth->csrfToken();

        $content = $this->capture($template, $data);
        $data['content'] = $content;

        return $this->capture(__DIR__ . '/templates/layout.php', $data);
    }

    /** @param array<string, mixed> $data */
    private function capture(string $template, array $data): string
    {
        if (!is_file($template)) {
            $template = __DIR__ . '/templates/' . $template . '.php';
        }
        if (!is_file($template)) {
            return '<div class="alert alert-error">Template tidak ditemukan.</div>';
        }

        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $template;
        } catch (\Throwable $exception) {
            ob_end_clean();
            return '<div class="alert alert-error">Gagal merender halaman: ' . e($exception->getMessage()) . '</div>';
        }

        return (string) ob_get_clean();
    }
}
