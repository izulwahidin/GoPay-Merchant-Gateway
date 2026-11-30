<?php

declare(strict_types=1);

namespace GopayGateway\Http;

use RuntimeException;

/** Dependency-free PSR-18-style HTTP client built on cURL. */
final class HttpClient implements HttpClientInterface
{
    /** cURL errors that happen before the request reaches the server. */
    private const CONNECT_ERRORS = [6, 7];

    public function __construct(
        private readonly int $defaultTimeout = 15,
        private readonly int $connectTimeout = 15,
        private readonly int $retries = 1,
    ) {
    }

    /** @param array<string, string> $headers */
    public function request(string $method, string $url, array $headers = [], ?array $body = null, ?int $timeout = null): HttpResult
    {
        $payload = $body === null ? null : (json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}');

        return $this->send($method, $url, $headers, $payload, $timeout);
    }

    /** @param array<string, string> $headers */
    public function get(string $url, array $headers = [], ?int $timeout = null): HttpResult
    {
        return $this->request('GET', $url, $headers, null, $timeout);
    }

    /** @param array<string, mixed> $body @param array<string, string> $headers */
    public function post(string $url, array $body, array $headers = [], ?int $timeout = null): HttpResult
    {
        return $this->request('POST', $url, $headers, $body, $timeout);
    }

    /** Send an exact raw body, useful when the receiver verifies a signature. */
    public function postRaw(
        string $url,
        string $body,
        array $headers = [],
        ?int $timeout = null,
        bool $followRedirects = true,
    ): HttpResult {
        return $this->send('POST', $url, $headers, $body, $timeout, $followRedirects);
    }

    private function send(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        ?int $timeout,
        bool $followRedirects = true,
    ): HttpResult
    {
        $attempt = 0;
        $lastError = '';

        while ($attempt <= $this->retries) {
            [$raw, $status, $error, $errorCode] = $this->once(
                $method,
                $url,
                $headers,
                $body,
                $timeout ?? $this->defaultTimeout,
                $followRedirects
            );

            if ($raw !== false) {
                return new HttpResult($status, $raw);
            }

            $lastError = $error;
            $attempt++;
            // Only retry failures that happened before the request reached the
            // server. Retrying a timed-out POST could send an OTP twice.
            if ($attempt > $this->retries || !in_array($errorCode, self::CONNECT_ERRORS, true)) {
                break;
            }
            usleep(400_000);
        }

        $host = parse_url($url, PHP_URL_HOST) ?: $url;
        throw new RuntimeException("Gagal terhubung ke {$host}: {$lastError}");
    }

    /**
     * @param array<string, string> $headers
     * @return array{0: string|false, 1: int, 2: string, 3: int}
     */
    private function once(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        int $timeout,
        bool $followRedirects,
    ): array
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Unable to initialize cURL');
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => $followRedirects,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_USERAGENT => $headers['User-Agent'] ?? $headers['user-agent'] ?? 'GopayGateway/1.0',
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($handle, $options);
        $raw = curl_exec($handle);
        $error = $raw === false ? curl_error($handle) : '';
        $errorCode = $raw === false ? curl_errno($handle) : 0;
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return [$raw, $status, $error, $errorCode];
    }
}
