<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use GopayGateway\Http\HttpClientInterface;
use GopayGateway\Http\HttpResult;
use GopayGateway\Support\Config;
use RuntimeException;

/** All outbound GoBiz / GoPay HTTP calls live here. No persistence, no globals. */
final class GobizService
{
    private readonly GobizAppVersion $appVersion;

    public function __construct(
        private readonly Config $config,
        private readonly HttpClientInterface $http,
        ?GobizAppVersion $appVersion = null,
    ) {
        $this->appVersion = $appVersion ?? new GobizAppVersion(
            $http,
            $config->string('cache_dir', dirname(__DIR__, 2) . '/data/cache')
        );
    }

    /** @return array{otp_token: string, length: int, duration: int, channel: string} */
    public function requestOtp(string $phone, ?string $uniqueId = null): array
    {
        $response = $this->postAuth(
            $this->config->string('gobiz.request_otp'),
            [
                'client_id' => $this->config->string('gobiz.client_id'),
                // GoBiz expects the national number here and the country code
                // in its own field. Sending "62..." here duplicates the prefix.
                'phone_number' => $this->nationalPhone($phone),
                'country_code' => $this->config->string('gobiz.country_code', '62'),
            ],
            $uniqueId,
            15
        );
        $this->assertOk($response, 'Gagal mengirim OTP');

        $body = $response->json();
        $otpToken = (string) ($this->value($body, ['data.otp_token', 'otp_token']) ?? '');
        if ($otpToken === '') {
            throw new RuntimeException('GoBiz tidak mengembalikan otp_token');
        }

        return [
            'otp_token' => $otpToken,
            'length' => (int) ($this->value($body, ['data.otp_length', 'otp_length']) ?? 4),
            'duration' => (int) ($this->value($body, ['data.otp_duration', 'otp_duration']) ?? 720),
            'channel' => (string) ($this->value($body, ['data.otp_channel', 'otp_channel']) ?? 'SMS'),
        ];
    }

    /** @return array{access_token: string, refresh_token: string} */
    public function verifyOtp(string $phone, string $otpToken, string $otp, ?string $uniqueId = null): array
    {
        $response = $this->postAuth(
            $this->config->string('gobiz.token'),
            [
                'client_id' => $this->config->string('gobiz.client_id'),
                'grant_type' => 'otp',
                'data' => ['otp' => $otp, 'otp_token' => $otpToken],
            ],
            $uniqueId,
            15
        );
        $this->assertOk($response, 'Verifikasi OTP gagal');

        return $this->tokens($response->json());
    }

    /** @return array{access_token: string, refresh_token: string} */
    public function refreshTokens(string $refreshToken, string $phone): array
    {
        $response = $this->postAuth(
            $this->config->string('gobiz.token'),
            [
                'client_id' => $this->config->string('gobiz.client_id'),
                'grant_type' => 'refresh_token',
                'data' => [
                    'refresh_token' => $refreshToken,
                    'phone_number' => $this->nationalPhone($phone),
                    'country_code' => $this->config->string('gobiz.country_code', '62'),
                ],
            ],
            null,
            10
        );
        $this->assertOk($response, 'Auto-refresh token gagal');

        return $this->tokens($response->json());
    }

    /** @return array{id: string, name: string} */
    public function fetchMerchantConfig(string $accessToken): array
    {
        $response = $this->http->get(
            $this->config->string('gobiz.user_config'),
            [
                'Authorization' => 'Bearer ' . $accessToken,
                'authentication-type' => 'go-id',
                'Origin' => $this->config->string('gobiz.origin'),
                'Referer' => $this->config->string('gobiz.origin') . '/',
                'User-Agent' => $this->config->string('gobiz.default_user_agent'),
                'Accept' => 'application/json, text/plain, */*',
            ],
            10
        );
        if (!$response->ok()) {
            return ['id' => '', 'name' => ''];
        }

        $data = $response->json();
        $merchant = $data['data'] ?? $data;
        if (!is_array($merchant)) {
            return ['id' => '', 'name' => ''];
        }

        return [
            'id' => (string) ($merchant['id'] ?? ''),
            'name' => (string) ($merchant['name'] ?? ''),
        ];
    }

    /** Headers used against the merchant-analytics transactions API. */
    public function apiHeaders(string $accessToken, string $cookie, string $userAgent): array
    {
        if ($cookie === '') {
            $cookie = 'access_token=' . $accessToken . '; refresh_token=; auth_method=goid';
        }

        return [
            'Authorization' => 'Bearer ' . $accessToken,
            'Cookie' => $cookie,
            'authentication-type' => 'go-id',
            'Accept' => 'application/json, text/plain, */*',
            'Content-Type' => 'application/json',
            'Origin' => $this->config->string('gobiz.origin'),
            'Referer' => $this->config->string('gobiz.origin') . '/',
            'User-Agent' => $userAgent !== '' ? $userAgent : $this->config->string('gobiz.default_user_agent'),
        ];
    }

    /** Convert a stored E.164/0-prefixed number to GoBiz's national format. */
    public function nationalPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '62')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }

    public function appVersion(): GobizAppVersion
    {
        return $this->appVersion;
    }

    /**
     * POST with the dashboard headers. If GoBiz says the app version is
     * outdated, re-detect the version from the live portal and retry once.
     *
     * @param array<string, mixed> $body
     */
    private function postAuth(string $url, array $body, ?string $uniqueId, int $timeout): HttpResult
    {
        $response = $this->http->post($url, $body, $this->authHeaders($uniqueId), $timeout);
        if (!$this->isVersionError($response)) {
            return $response;
        }

        // Refresh detection + caching happens in GobizAppVersion; its cache
        // file records the new version and fetch time.
        $this->appVersion->refresh();

        return $this->http->post($url, $body, $this->authHeaders($uniqueId), $timeout);
    }

    private function isVersionError(HttpResult $response): bool
    {
        if (!in_array($response->status, [400, 401, 403], true)) {
            return false;
        }

        return preg_match(
            '/perbarui versi|versi aplikasi|update your (app|version)|outdated|app version/i',
            $response->raw
        ) === 1;
    }

    /** @param array<string, mixed> $data @param list<string> $paths */
    private function value(array $data, array $paths): mixed
    {
        foreach ($paths as $path) {
            $current = $data;
            foreach (explode('.', $path) as $segment) {
                if (!is_array($current) || !array_key_exists($segment, $current)) {
                    continue 2;
                }
                $current = $current[$segment];
            }
            if ($current !== null && $current !== '') {
                return $current;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $data */
    private function tokens(array $data): array
    {
        $body = $data['data'] ?? $data;
        if (!is_array($body)) {
            throw new RuntimeException('Respons token GoBiz tidak valid');
        }

        $access = (string) ($body['access_token'] ?? '');
        $refresh = (string) ($body['refresh_token'] ?? '');
        if ($access === '') {
            throw new RuntimeException('Access token tidak ditemukan dalam respons GoBiz');
        }

        return ['access_token' => $access, 'refresh_token' => $refresh];
    }

    /** @return array<string, string> */
    private function authHeaders(?string $uniqueId = null): array
    {
        $uniqueId ??= uuid();

        return [
            'accept' => 'application/json, text/plain, */*',
            'accept-language' => 'id',
            'authentication-type' => 'go-id',
            'content-type' => 'application/json',
            'gojek-country-code' => 'ID',
            'gojek-timezone' => $this->config->string('gobiz.timezone', 'Asia/Jakarta'),
            'origin' => $this->config->string('gobiz.origin'),
            'referer' => $this->config->string('gobiz.origin') . '/',
            'user-agent' => $this->config->string('gobiz.default_user_agent'),
            'x-appid' => $this->config->string('gobiz.app_id'),
            'x-appversion' => $this->appVersion->get(),
            'x-deviceos' => 'Web',
            'x-phonemake' => 'Windows 10 64-bit',
            'x-phonemodel' => 'Chrome 150.0.0.0 on Windows 10 64-bit',
            'x-platform' => 'Web',
            'x-uniqueid' => $uniqueId,
            'x-user-locale' => 'en-GB',
            'x-user-type' => 'merchant',
        ];
    }

    private function assertOk(HttpResult $response, string $context): void
    {
        if ($response->ok()) {
            return;
        }
        throw new RuntimeException($context . ': ' . $response->errorSummary());
    }
}
