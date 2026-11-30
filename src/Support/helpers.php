<?php

declare(strict_types=1);

if (!function_exists('e')) {
    /** Escape a value for safe output inside HTML. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('asset')) {
    /** Asset URL with an mtime-based query string so uploads bypass browser caches. */
    function asset(string $path): string
    {
        $relative = ltrim($path, '/');
        $file = dirname(__DIR__, 2) . '/public/' . $relative;
        $version = is_file($file) ? (string) filemtime($file) : '';

        return '/' . $relative . ($version !== '' ? '?v=' . $version : '');
    }
}

if (!function_exists('money_idr')) {
    /** Format an integer amount as Indonesian Rupiah. */
    function money_idr(int|string $amount): string
    {
        return 'Rp ' . number_format((int) $amount, 0, ',', '.');
    }
}

if (!function_exists('now_utc')) {
    /** Current UTC timestamp in ISO-8601 form, safe for SQLite lexical sorting. */
    function now_utc(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }
}

if (!function_exists('random_token')) {
    /** URL-safe cryptographically random token. */
    function random_token(int $bytes = 24): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}

if (!function_exists('uuid')) {
    /** RFC 4122 version 4 UUID. */
    function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}

if (!function_exists('icon')) {
    /**
     * Inline SVG icon (Heroicons-style outline). Never use emoji as UI icons.
     */
    function icon(string $name, string $class = ''): string
    {
        $paths = [
            'shield' => '<path d="M12 3 5 6v5c0 4.4 2.9 8.5 7 10 4.1-1.5 7-5.6 7-10V6l-7-3Z"/><path d="m9 12 2 2 4-4"/>',
            'key' => '<circle cx="8" cy="15" r="4"/><path d="m10.9 12.1 8-8M17 6l2 2M14 9l2 2"/>',
            'qr' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM19 19h2v2h-2zM14 19h2v2h-2zM19 14h2v2h-2z"/>',
            'webhook' => '<circle cx="12" cy="6" r="2.5"/><circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="M12 8.5v4M10.5 15.5 7.5 17M13.5 15.5l3 1.5M12 12.5H6v3M12 12.5h6v3"/>',
            'chart' => '<path d="M4 19V5M4 19h16M8 15l4-5 3 3 4-6"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'check' => '<path d="m5 12 4 4L19 6"/>',
            'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
            'x-circle' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
            'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
            'refresh' => '<path d="M20 11a8 8 0 1 0-2.3 6.2"/><path d="M20 5v6h-6"/>',
            'logout' => '<path d="M10 17l5-5-5-5M15 12H4M20 4v16"/>',
            'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
            'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M18.4 5.6 17 7M7 17l-1.4 1.4"/>',
            'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        ];

        return '<svg class="icon ' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . ($paths[$name] ?? '') . '</svg>';
    }
}
