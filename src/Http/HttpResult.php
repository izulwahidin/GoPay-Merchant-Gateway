<?php

declare(strict_types=1);

namespace GopayGateway\Http;

final class HttpResult
{
    public function __construct(
        public readonly int $status,
        public readonly string $raw,
    ) {
    }

    public function json(): array
    {
        $decoded = json_decode($this->raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /** Short, log-safe description of a non-2xx response. */
    public function errorSummary(): string
    {
        $body = mb_substr(preg_replace('/\s+/', ' ', $this->raw) ?: '', 0, 300);

        return "HTTP {$this->status}: {$body}";
    }
}
