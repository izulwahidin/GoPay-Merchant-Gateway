<?php

declare(strict_types=1);

namespace GopayGateway\Http;

/** Thin abstraction over the superglobals, with JSON body support. */
final class Request
{
    private readonly string $method;
    private readonly string $path;
    /** @var array<string, string> */
    private readonly array $headers;
    /** @var array<string, mixed> */
    private readonly array $body;
    /** @var array<string, mixed> */
    private readonly array $query;

    public function __construct(
        private readonly ?string $configuredBaseUrl = null,
        private readonly bool $trustProxyHeaders = false,
    ) {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $this->path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $this->headers = $this->readHeaders();
        $this->query = $_GET ?? [];
        $this->body = $this->readBody();
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return rtrim($this->path, '/') ?: '/';
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function header(string $name, string $default = ''): string
    {
        $normalized = strtolower($name);
        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === $normalized) {
                return $value;
            }
        }

        return $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->body)) {
            return $this->body[$key];
        }
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }

        return $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    public function apiKey(): ?string
    {
        $key = $this->header('X-Api-Key');
        if ($key === '') {
            $key = (string) ($this->query['api_key'] ?? $this->query['apikey'] ?? '');
        }

        return $key !== '' ? $key : null;
    }

    public function userAgent(): string
    {
        return $this->header('User-Agent', 'GopayGateway/1.0');
    }

    public function baseUrl(): string
    {
        $configured = trim($this->configuredBaseUrl ?? '');
        if ($configured !== '') {
            return $configured;
        }

        // Forwarded headers are only honoured behind a configured trusted
        // proxy; otherwise they would let a client inject the public URL.
        $protocol = 'http';
        if ($this->trustProxyHeaders) {
            $forwarded = strtolower($this->header('X-Forwarded-Proto'));
            $protocol = in_array($forwarded, ['http', 'https'], true) ? $forwarded : $protocol;
        } elseif (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            $protocol = 'https';
        }

        $host = $this->trustProxyHeaders
            ? ($this->header('X-Forwarded-Host') ?: $this->header('Host'))
            : $this->header('Host');
        $host = is_string($host) ? $host : '';
        if ($host === '' || preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) !== 1) {
            $host = 'localhost';
        }

        return $protocol . '://' . $host;
    }

    public function ip(): string
    {
        if ($this->trustProxyHeaders) {
            $forwarded = trim(explode(',', $this->header('X-Forwarded-For'))[0]);
            if (filter_var($forwarded, FILTER_VALIDATE_IP) !== false) {
                return $forwarded;
            }
        }
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : 'unknown';
    }

    /** @return array<string, string> */
    private function readHeaders(): array
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        if (!is_array($headers)) {
            $headers = [];
        }
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_') && is_string($value)) {
                $name = str_replace('_', '-', substr($key, 5));
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    /** @return array<string, mixed> */
    private function readBody(): array
    {
        $contentType = strtolower($this->header('Content-Type'));
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input') ?: '';
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return $_POST ?? [];
    }
}
