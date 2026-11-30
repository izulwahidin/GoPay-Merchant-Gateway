<?php

declare(strict_types=1);

use GopayGateway\Http\HttpClientInterface;
use GopayGateway\Http\HttpResult;

/** Recorded HTTP client used by the functional tests. */
final class FakeHttpClient implements HttpClientInterface
{
    /** @var list<array<string, mixed>> */
    public array $calls = [];

    /** @var list<HttpResult> */
    private array $queue = [];

    public function push(int $status, array|string $body): void
    {
        $this->queue[] = new HttpResult(
            $status,
            is_string($body) ? $body : (json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')
        );
    }

    public function pushResult(HttpResult $result): void
    {
        $this->queue[] = $result;
    }

    public function request(string $method, string $url, array $headers = [], ?array $body = null, ?int $timeout = null): HttpResult
    {
        return $this->record($method, $url, $headers, $body);
    }

    public function get(string $url, array $headers = [], ?int $timeout = null): HttpResult
    {
        return $this->record('GET', $url, $headers, null);
    }

    public function post(string $url, array $body, array $headers = [], ?int $timeout = null): HttpResult
    {
        return $this->record('POST', $url, $headers, $body);
    }

    public function postRaw(
        string $url,
        string $body,
        array $headers = [],
        ?int $timeout = null,
        bool $followRedirects = true,
    ): HttpResult {
        $result = $this->record('POST', $url, $headers, $body);
        $this->calls[count($this->calls) - 1]['follow_redirects'] = $followRedirects;

        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function callsTo(string $needle): array
    {
        return array_values(array_filter(
            $this->calls,
            static fn (array $call): bool => str_contains((string) $call['url'], $needle)
        ));
    }

    private function record(string $method, string $url, array $headers, mixed $body): HttpResult
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        return array_shift($this->queue) ?? new HttpResult(200, '{}');
    }
}
