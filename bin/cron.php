<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GopayGateway\App;
use GopayGateway\Domain\Enums\PaymentStatus;

$app = new App();
$summary = [
    'refreshed' => 0,
    'failed' => 0,
    'verified' => 0,
    'paid' => 0,
    'verify_errors' => 0,
    'expired' => 0,
    'webhooks_sent' => 0,
    'webhooks_failed' => 0,
];

// 0. Verifikasi pembayaran pending (termasuk yang baru kedaluwarsa).
$verification = $app->paymentService->verifyPending(20, 30);
$summary['verified'] = $verification['checked'];
$summary['paid'] = $verification['paid'];
$summary['verify_errors'] = $verification['errors'];

// 1. Segarkan token yang hampir kedaluwarsa.
foreach ($app->tenants->all() as $tenant) {
    $session = $app->sessions->get($tenant);
    if ($session === null || !$session->isExpiring($app->config->int('token_refresh_threshold_seconds', 300))) {
        continue;
    }
    try {
        $app->sessions->refresh($tenant);
        $summary['refreshed']++;
    } catch (\Throwable $exception) {
        $summary['failed']++;
        $app->logger->error($tenant->id, 'Cron refresh token gagal: ' . $exception->getMessage());
    }
}

// 2. Tandai QRIS kedaluwarsa dan kirim event webhook.
foreach ($app->payments->expiring() as $payment) {
    $tenant = $app->tenants->find($payment->tenantId);
    if ($tenant === null || $payment->status !== PaymentStatus::Pending) {
        continue;
    }
    $app->paymentService->expire($tenant, $payment);
    $summary['expired']++;
}

// 3. Kirim antrean webhook yang jatuh tempo.
$webhooks = $app->webhooks->processDue(100);
$summary['webhooks_sent'] = $webhooks['sent'];
$summary['webhooks_failed'] = $webhooks['failed'];

// 4. Housekeeping.
$app->otp->prune();
$app->claims->prune();
$app->logs->prune($app->config->int('log_limit', 200) * 5);
$app->rateLimiter->prune();

echo '[' . now_utc() . '] ' . json_encode($summary) . PHP_EOL;
