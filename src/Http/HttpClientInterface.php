<?php

declare(strict_types=1);

namespace GopayGateway\Http;

interface HttpClientInterface
{
    /** @param array<string, string> $headers */
    public function request(string $method, string $url, array $headers = [], ?array $body = null, ?int $timeout = null): HttpResult;

    /** @param array<string, string> $headers */
    public function get(string $url, array $headers = [], ?int $timeout = null): HttpResult;

    /** @param array<string, mixed> $body @param array<string, string> $headers */
    public function post(string $url, array $body, array $headers = [], ?int $timeout = null): HttpResult;

    /** @param array<string, string> $headers */
    public function postRaw(
        string $url,
        string $body,
        array $headers = [],
        ?int $timeout = null,
        bool $followRedirects = true,
    ): HttpResult;
}
