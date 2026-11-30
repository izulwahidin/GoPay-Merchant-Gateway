<?php

declare(strict_types=1);

use GopayGateway\Support\Env;

$dbPath = Env::get('DB_PATH', 'data/gateway.sqlite');

// A relative DB_PATH must resolve against the project root, not PHP's CWD
// (which is public/ when running `php -S ... -t public`).
if ($dbPath === ''
    || (!str_starts_with($dbPath, '/') && preg_match('/^[A-Za-z]:[\\\\\/]/', $dbPath) !== 1)) {
    $dbPath = dirname(__DIR__) . '/' . ($dbPath === '' ? 'data/gateway.sqlite' : $dbPath);
}

return [
    'name' => 'Wahidin Solutions Hub · GoPay Merchant Gateway',
    'db_path' => $dbPath,
    'cache_dir' => dirname(__DIR__) . '/data/cache',
    'base_url' => rtrim(Env::get('APP_BASE_URL'), '/'),
    'timezone' => Env::get('APP_TIMEZONE', 'Asia/Jakarta'),
    'log_level' => Env::get('LOG_LEVEL', 'info'),
    // Khusus reverse proxy: alamat IP proxy yang boleh mengirim header X-Forwarded-*.
    'trusted_proxies' => array_values(array_filter(array_map(
        'trim',
        explode(',', Env::get('TRUSTED_PROXIES', ''))
    ))),

    'gobiz' => [
        'request_otp' => 'https://api.gobiz.co.id/goid/login/request',
        'token' => 'https://api.gobiz.co.id/goid/token',
        'user_config' => 'https://api.gobiz.co.id/goresto/v5/public/users/config',
        'transactions' => 'https://api.gojekapi.com/merchant-analytics/v2/merchants/transactions',
        'client_id' => 'go-biz-web-new',
        'app_id' => 'go-biz-web-dashboard',
        // Auto-detected and cached by GobizAppVersion; this is only a fallback.
        'app_version' => \GopayGateway\Service\GobizAppVersion::FALLBACK,
        'origin' => 'https://portal.gofoodmerchant.co.id',
        'country_code' => '62',
        'timezone' => 'Asia/Jakarta',
        'default_user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36',
    ],

    'qris_ttl_seconds' => 300,
    'otp_ttl_seconds' => 720,
    'token_ttl_seconds' => 86400,
    'token_refresh_threshold_seconds' => 300,
    'web_session_ttl_seconds' => 7 * 86400,
    'webhook_max_attempts' => 5,
    'webhook_timeout_seconds' => 10,
    'log_limit' => 200,
    'page_size' => 20,
    // GoPay merchant-analytics mengembalikan gross_amount dalam minor units (sen).
    'gopay_amount_divisor' => 100,

    // Kosongkan untuk memakai generator QR lokal (endroid/qr-code).
    'qr_image_provider' => 'https://api.qrserver.com/v1/create-qr-code/?size=260x260&data=',
];
