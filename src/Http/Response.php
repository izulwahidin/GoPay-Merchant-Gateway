<?php

declare(strict_types=1);

namespace GopayGateway\Http;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status = 200,
        public readonly string $body = '',
        public readonly array $headers = [],
    ) {
    }

    public static function json(array $data, int $status = 200): self
    {
        return new self($status, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}', [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($status, $html, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self($status, $text, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public static function redirect(string $url): self
    {
        return new self(302, '', ['Location' => $url]);
    }

    public static function download(string $content, string $contentType): self
    {
        return new self(200, $content, ['Content-Type' => $contentType, 'Cache-Control' => 'public, max-age=300']);
    }

    /** @return array<string, string> */
    public static function securityHeaders(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            // Alpine uses inline x-data/x-on attributes, hence 'unsafe-inline'
            // for scripts and styles (the QR template also has inline CSS).
            // Alpine evaluates x-data/x-on expressions with new Function(),
            // so script-src must allow 'unsafe-eval' for the UI to work.
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; "
                . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
                . "font-src 'self' https://fonts.gstatic.com; "
                . "img-src 'self' data: https://api.qrserver.com; "
                . "connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        ];
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach (self::securityHeaders() + $this->headers as $name => $value) {
            header("{$name}: {$value}", true);
        }
        echo $this->body;
    }
}
