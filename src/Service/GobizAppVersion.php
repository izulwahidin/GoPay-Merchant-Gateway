<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use GopayGateway\Http\HttpClientInterface;
use RuntimeException;

/**
 * Keeps the GoBiz web-dashboard version current without asking the user to
 * edit .env. The live portal page carries the canonical `platform-v...`
 * string; we read it once, cache it locally, and refresh only when GoBiz
 * rejects a request for being outdated.
 */
final class GobizAppVersion
{
    public const FALLBACK = 'platform-v3.131.0-93e290ae';

    private const PORTAL_URL = 'https://portal.gofoodmerchant.co.id/';

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $cacheDir,
    ) {
    }

    public function get(): string
    {
        $cached = $this->readCache();
        if ($cached !== null) {
            return $cached;
        }

        return self::FALLBACK;
    }

    /** Fetch the current version from the portal and cache it. */
    public function refresh(): string
    {
        try {
            $response = $this->http->get(self::PORTAL_URL, [
                'Accept' => 'text/html',
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36',
            ], 15);
        } catch (\Throwable) {
            return $this->get();
        }

        if (!$response->ok() || preg_match('/platform-v[0-9][0-9A-Za-z._-]*/', $response->raw, $match) !== 1) {
            return $this->get();
        }

        $version = $match[0];
        $this->writeCache($version);

        return $version;
    }

    /** Clear the cache so the next request re-detects the version. */
    public function forget(): void
    {
        $file = $this->cacheFile();
        if (is_file($file)) {
            @unlink($file);
        }
    }

    private function readCache(): ?string
    {
        $file = $this->cacheFile();
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        $version = is_array($data) ? ($data['version'] ?? null) : null;

        return is_string($version) && $version !== '' ? $version : null;
    }

    private function writeCache(string $version): void
    {
        $directory = $this->cacheDir;
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException("Cannot create cache directory: {$directory}");
        }
        $file = $this->cacheFile();
        file_put_contents($file, json_encode([
            'version' => $version,
            'fetched_at' => now_utc(),
        ], JSON_UNESCAPED_SLASHES));
        @chmod($file, 0600);
    }

    private function cacheFile(): string
    {
        return rtrim($this->cacheDir, '/') . '/gobiz_app_version.json';
    }
}
