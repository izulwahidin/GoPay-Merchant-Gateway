<?php

declare(strict_types=1);

namespace GopayGateway\Controller;

use GopayGateway\App;
use GopayGateway\Domain\Enums\PaymentStatus;
use GopayGateway\Domain\Tenant;
use GopayGateway\Http\HttpException;
use GopayGateway\Http\Request;
use GopayGateway\Http\Response;
use Throwable;

final class TenantController
{
    public function __construct(private readonly App $app)
    {
    }

    public function showRegister(): Response
    {
        if ($this->app->auth->tenant() !== null) {
            return Response::redirect('/dashboard');
        }

        return Response::html($this->app->view->render('register', [], 'Daftar Tenant'));
    }

    public function register(Request $request): Response
    {
        $this->assertCsrf($request);
        if (!$this->app->rateLimiter->hit('register:' . $request->ip(), 5, 3600)) {
            throw HttpException::tooManyRequests('Terlalu banyak pendaftaran dari alamat ini. Coba lagi nanti.');
        }
        $old = [
            'name' => trim((string) $request->input('name', '')),
            'phone' => (string) $request->input('phone', ''),
            'qris_static' => trim((string) $request->input('qris_static', '')),
            'merchant_id' => trim((string) $request->input('merchant_id', '')),
        ];
        $errors = [];

        if (mb_strlen($old['name']) < 2) {
            $errors['name'] = 'Nama tenant minimal 2 karakter.';
        }
        $phone = $this->normalizePhone($old['phone']);
        if (strlen($phone) < 8 || strlen($phone) > 15) {
            $errors['phone'] = 'Nomor HP tidak valid.';
        } elseif ($this->app->tenants->findByPhone($phone) !== null) {
            $errors['phone'] = 'Nomor HP sudah terdaftar.';
        }
        if ($old['qris_static'] === '') {
            $errors['qris_static'] = 'QRIS statis wajib diisi.';
        } else {
            $error = $this->validateStaticQris($old['qris_static']);
            if ($error !== null) {
                $errors['qris_static'] = $error;
            }
        }

        if ($errors !== []) {
            return Response::html($this->app->view->render('register', [
                'errors' => $errors,
                'old' => $old,
            ], 'Daftar Tenant'), 400);
        }

        $apiKey = 'gpay_' . random_token(24);
        $slug = $this->slugify($old['name']) . '-' . strtolower(random_token(3));

        $tenant = $this->app->tenants->create([
            'name' => $old['name'],
            'slug' => $slug,
            'phone_number' => $phone,
            'api_key_hash' => hash('sha256', $apiKey),
            'api_key_prefix' => substr($apiKey, 0, 12),
            'qris_static' => $old['qris_static'],
            'merchant_id' => $old['merchant_id'],
            'is_admin' => $this->app->tenants->count() === 0,
        ]);

        $this->app->logger->success($tenant->id, 'Tenant baru didaftarkan: ' . $tenant->name);

        return Response::html($this->app->view->render('register', [
            'createdKey' => $apiKey,
        ], 'Tenant Berhasil Dibuat'));
    }

    public function dashboard(): Response
    {
        $tenant = $this->requireTenant();
        $session = $this->app->sessions->get($tenant);
        $tokenLabel = 'Belum login';
        if ($session !== null) {
            $tokenLabel = $session->isExpiring($this->app->config->int('token_refresh_threshold_seconds', 300))
                ? 'Perlu disegarkan'
                : 'Aktif';
        }

        return Response::html($this->app->view->render('dashboard', [
            'tenant' => $tenant,
            'hasSession' => $session !== null,
            'tokenLabel' => $tokenLabel,
            'paidCount' => $this->app->payments->countForTenant($tenant->id, PaymentStatus::Paid),
            'paidTotal' => $this->app->payments->sumPaidForTenant($tenant->id),
            'baseUrl' => $this->app->config->string('base_url') ?: 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
        ], 'Dashboard'));
    }

    public function settings(): Response
    {
        $tenant = $this->requireTenant();

        return Response::html($this->app->view->render('settings', [
            'tenant' => $tenant,
            'qrisIsStatic' => $this->app->qris->isStatic($tenant->qrisStatic),
        ], 'Pengaturan Tenant'));
    }

    public function saveSettings(Request $request): Response
    {
        $this->assertCsrf($request);
        $tenant = $this->requireTenant();
        $name = trim((string) $request->input('name', ''));
        $qris = trim((string) $request->input('qris_static', ''));
        $merchantId = trim((string) $request->input('merchant_id', ''));
        $errors = [];
        $ttlInput = trim((string) $request->input('qris_ttl_minutes', ''));
        $ttlSeconds = null;
        if ($ttlInput !== '') {
            $minutes = filter_var($ttlInput, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 60],
            ]);
            if ($minutes === false) {
                $errors['qris_ttl_minutes'] = 'Masa berlaku QRIS harus antara 1 dan 60 menit.';
            } else {
                $ttlSeconds = $minutes * 60;
            }
        }

        $qrisError = $this->validateStaticQris($qris);
        if ($qrisError !== null) {
            $errors['qris_static'] = $qrisError;
        }
        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Nama tenant minimal 2 karakter.';
        }
        if ($errors !== []) {
            return Response::html($this->app->view->render('settings', [
                'tenant' => $tenant,
                'errors' => $errors,
            ], 'Pengaturan Tenant'), 400);
        }

        $this->app->tenants->update($tenant->id, [
            'name' => $name,
            'qris_static' => $qris,
            'merchant_id' => $merchantId,
            'qris_ttl_seconds' => $ttlSeconds,
        ]);
        $this->app->logger->info($tenant->id, 'Konfigurasi tenant diperbarui');
        $this->app->auth->setFlash(['success' => 'Konfigurasi berhasil disimpan.']);

        return Response::redirect('/dashboard/settings');
    }

    public function saveWebhook(Request $request): Response
    {
        $this->assertCsrf($request);
        $tenant = $this->requireTenant();
        $url = trim((string) $request->input('webhook_url', ''));
        $secret = trim((string) $request->input('webhook_secret', ''));
        $enabled = $request->input('webhook_enabled') !== null;

        if ($url !== '') {
            if (filter_var($url, FILTER_VALIDATE_URL) === false) {
                $this->app->auth->setFlash(['error' => 'URL webhook tidak valid.']);
                return Response::redirect('/dashboard/settings');
            }
            try {
                $this->app->webhookValidator->validate($url);
            } catch (\Throwable $exception) {
                $this->app->auth->setFlash(['error' => $exception->getMessage()]);
                return Response::redirect('/dashboard/settings');
            }
        }
        if ($enabled && ($url === '' || mb_strlen($secret) < 16)) {
            $this->app->auth->setFlash(['error' => 'Webhook aktif memerlukan URL dan secret minimal 16 karakter.']);
            return Response::redirect('/dashboard/settings');
        }

        $this->app->tenants->update($tenant->id, [
            'webhook_url' => $url !== '' ? $url : null,
            'webhook_secret' => $secret !== '' ? $secret : null,
            'webhook_enabled' => (int) $enabled,
        ]);
        if ($secret !== '' && $secret !== $tenant->webhookSecret) {
            // Keep queued deliveries verifiable by the receiver's new secret.
            $this->app->webhookRepo->updatePendingSecrets($tenant->id, $secret);
        }
        $this->app->logger->info($tenant->id, 'Konfigurasi webhook diperbarui');
        $this->app->auth->setFlash(['success' => 'Konfigurasi webhook berhasil disimpan.']);

        return Response::redirect('/dashboard/settings');
    }

    public function testWebhook(Request $request): Response
    {
        $this->assertCsrf($request);
        $tenant = $this->requireTenant();
        try {
            $this->app->webhooks->test($tenant);
            $this->app->auth->setFlash(['success' => 'Webhook test berhasil dikirim.']);
        } catch (Throwable $exception) {
            $this->app->auth->setFlash(['error' => 'Webhook test gagal: ' . $exception->getMessage()]);
        }

        return Response::redirect('/dashboard/settings');
    }

    public function rotateKey(Request $request): Response
    {
        $this->assertCsrf($request);
        $tenant = $this->requireTenant();
        $newKey = 'gpay_' . random_token(24);
        $this->app->tenants->update($tenant->id, [
            'api_key_hash' => hash('sha256', $newKey),
            'api_key_prefix' => substr($newKey, 0, 12),
        ]);
        $this->app->logger->warning($tenant->id, 'API key dirotasi');
        $this->app->auth->setFlash(['success' => 'API key berhasil dirotasi.']);

        return Response::html($this->app->view->render('settings', [
            'tenant' => $this->app->tenants->find($tenant->id),
            'rotatedKey' => $newKey,
        ], 'Pengaturan Tenant'));
    }

    public function disconnect(Request $request): Response
    {
        $this->assertCsrf($request);
        $tenant = $this->requireTenant();
        $this->app->sessions->invalidate($tenant);
        $this->app->auth->setFlash(['success' => 'Sesi GoPay diputus. Silakan login OTP ulang.']);

        return Response::redirect('/dashboard/settings');
    }

    public function refreshSession(Request $request): Response
    {
        $this->assertCsrf($request);
        $tenant = $this->requireTenant();
        try {
            $this->app->sessions->refresh($tenant);
            $this->app->auth->setFlash(['success' => 'Token GoPay berhasil disegarkan.']);
        } catch (Throwable $exception) {
            $this->app->auth->setFlash(['error' => 'Gagal menyegarkan token: ' . $exception->getMessage()]);
        }

        return Response::redirect('/dashboard');
    }

    public function payments(): Response
    {
        $tenant = $this->requireTenant();

        return Response::html($this->app->view->render('payments', [
            'payments' => $this->app->payments->forTenant($tenant->id, 100),
        ], 'Pembayaran'));
    }

    public function logs(): Response
    {
        $tenant = $this->requireTenant();

        return Response::html($this->app->view->render('logs', [
            'logs' => $this->app->logs->latest($tenant->id, $this->app->config->int('log_limit', 200)),
        ], 'Log Aktivitas'));
    }

    public function webhooks(): Response
    {
        $tenant = $this->requireTenant();

        return Response::html($this->app->view->render('webhooks', [
            'tenant' => $tenant,
            'deliveries' => $this->app->webhookRepo->forTenant($tenant->id, 100),
        ], 'Webhook'));
    }

    private function requireTenant(): Tenant
    {
        $tenant = $this->app->auth->tenant();
        if ($tenant === null) {
            throw HttpException::unauthorized('Silakan login OTP terlebih dahulu.');
        }

        return $tenant;
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->app->auth->validCsrf($request)) {
            throw HttpException::badRequest('Token CSRF tidak valid. Muat ulang halaman dan coba lagi.');
        }
    }

    private function validateStaticQris(string $qris): ?string
    {
        if ($qris === '') {
            return 'QRIS statis wajib diisi.';
        }
        if (!$this->app->qris->isValidStatic($qris)) {
            return 'Checksum QRIS tidak cocok. Salin ulang kode QRIS dari aplikasi GoBiz.';
        }
        try {
            $this->app->qris->generateDynamic($qris, 1000);
        } catch (Throwable $exception) {
            return 'Format QRIS tidak valid: ' . $exception->getMessage();
        }
        if (!$this->app->qris->isStatic($qris)) {
            return 'Ini adalah QRIS dinamis (tag 01 = 12), bukan QRIS statis. '
                . 'Salin QRIS statis dari aplikasi GoBiz (tag 01 = 11).';
        }

        return null;
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '62')) {
            return $digits;
        }
        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        return $digits;
    }

    private function slugify(string $name): string
    {
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name) ?? 'tenant', '-'));

        return $slug !== '' ? $slug : 'tenant';
    }
}
