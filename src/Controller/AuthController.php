<?php

declare(strict_types=1);

namespace GopayGateway\Controller;

use DateTimeImmutable;
use GopayGateway\App;
use GopayGateway\Http\HttpException;
use GopayGateway\Http\Request;
use GopayGateway\Http\Response;
use Throwable;

final class AuthController
{
    public function __construct(private readonly App $app)
    {
    }

    public function showLogin(): Response
    {
        if ($this->app->auth->tenant() !== null) {
            return Response::redirect('/dashboard');
        }

        return Response::html($this->app->view->render('login', [], 'Login OTP'));
    }

    public function requestOtp(Request $request): Response
    {
        $this->assertCsrf($request);
        $phone = $this->normalizePhone((string) $request->input('phone', ''));

        if (strlen($phone) < 8 || strlen($phone) > 15) {
            return $this->loginError('Nomor HP tidak valid.', $phone);
        }

        $tenant = $this->app->tenants->findByPhone($phone);
        if ($tenant === null) {
            return $this->loginError('Nomor HP belum terdaftar. Silakan daftar tenant terlebih dahulu.', $phone);
        }
        if (!$this->app->rateLimiter->hit("otp_request:{$tenant->id}:{$phone}", 5, 600)) {
            throw HttpException::tooManyRequests('Terlalu banyak permintaan OTP. Tunggu beberapa menit.');
        }

        // GoBiz treats x-uniqueid as a device fingerprint: it must stay the
        // same between the OTP request and its verification.
        $uniqueId = uuid();
        try {
            $result = $this->app->gobiz->requestOtp($phone, $uniqueId);
            $challenge = $this->app->otp->create(
                $tenant->id,
                $phone,
                $result['otp_token'],
                $result['length'],
                min($result['duration'], $this->app->config->int('otp_ttl_seconds', 720)),
                $uniqueId
            );
        } catch (Throwable $exception) {
            // Log the upstream detail, but never echo raw API error bodies to
            // the browser (they can disclose internal implementation details).
            $this->app->logger->error($tenant->id, 'Gagal mengirim OTP: ' . $exception->getMessage());
            return $this->loginError('Gagal mengirim OTP. Periksa nomor GoBiz dan coba lagi.', $phone);
        }

        return Response::html($this->app->view->render('otp', [
            'otpRequestId' => (int) ($challenge['id'] ?? 0),
            'maskedPhone' => $this->maskPhone($phone),
            'channel' => $result['channel'],
            'duration' => $result['duration'],
            'length' => $result['length'],
        ], 'Verifikasi OTP'));
    }

    public function verifyOtp(Request $request): Response
    {
        $this->assertCsrf($request);
        $id = (int) $request->input('otp_request_id', 0);
        $challenge = $this->app->otp->findAny($id);
        if ($challenge === null) {
            return $this->otpError('Permintaan OTP tidak ditemukan atau sudah kedaluwarsa.', $id);
        }
        if (!$this->app->rateLimiter->hit("otp_verify:{$id}", 5, 600)) {
            $this->app->otp->consume($id);
            throw HttpException::tooManyRequests('Terlalu banyak percobaan OTP. Minta kode OTP baru.');
        }

        $expiresAt = new DateTimeImmutable((string) $challenge['expires_at']);
        if ($expiresAt->getTimestamp() <= time()) {
            $this->app->otp->consume($id);
            return $this->otpError('Kode OTP sudah kedaluwarsa. Silakan kirim ulang.', $id);
        }

        $otp = preg_replace('/\D+/', '', (string) $request->input('otp', '')) ?? '';
        if ($otp === '') {
            return $this->otpError('Kode OTP wajib diisi.', $id);
        }

        try {
            $tokens = $this->app->gobiz->verifyOtp(
                (string) $challenge['phone_number'],
                (string) $challenge['otp_token'],
                $otp,
                (string) ($challenge['unique_id'] ?? '')
            );
            $merchant = $this->app->gobiz->fetchMerchantConfig($tokens['access_token']);
            $current = $this->app->tenants->find((int) $challenge['tenant_id']);
            if ($current === null) {
                throw new \RuntimeException('Tenant tidak ditemukan');
            }

            $this->app->sessions->store($current, (string) $challenge['phone_number'], $tokens, $merchant);
            $this->app->tenants->update($current->id, [
                'merchant_id' => $merchant['id'] !== '' ? $merchant['id'] : $current->merchantId,
                'outlet_name' => $merchant['name'] !== '' ? $merchant['name'] : $current->outletName,
            ]);
            $this->app->otp->consume($id);
            $this->app->auth->login($current);
            $this->app->logger->success($current->id, 'Login OTP berhasil untuk ' . $current->name);
            $this->app->auth->setFlash(['success' => 'Login OTP berhasil. Selamat datang, ' . $current->name . '.']);

            return Response::redirect('/dashboard');
        } catch (Throwable $exception) {
            $this->app->logger->error((int) $challenge['tenant_id'], 'Verifikasi OTP gagal: ' . $exception->getMessage());
            return $this->otpError('Kode OTP tidak valid atau sudah kedaluwarsa.', $id);
        }
    }

    public function logout(Request $request): Response
    {
        $this->assertCsrf($request);
        $this->app->auth->logout();

        return Response::redirect('/');
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->app->auth->validCsrf($request)) {
            throw HttpException::badRequest('Token CSRF tidak valid. Muat ulang halaman dan coba lagi.');
        }
    }

    private function loginError(string $message, string $phone): Response
    {
        return Response::html($this->app->view->render('login', [
            'error' => $message,
            'phone' => $phone,
        ], 'Login OTP'), 400);
    }

    private function otpError(string $message, int $id): Response
    {
        $challenge = $this->app->otp->findAny($id) ?? [];

        return Response::html($this->app->view->render('otp', [
            'error' => $message,
            'otpRequestId' => $id,
            'maskedPhone' => $this->maskPhone((string) ($challenge['phone_number'] ?? '')),
            'length' => (int) ($challenge['otp_length'] ?? 4),
            'duration' => 720,
        ], 'Verifikasi OTP'), 400);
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

    private function maskPhone(string $phone): string
    {
        if (strlen($phone) < 6) {
            return $phone;
        }

        return substr($phone, 0, 4) . str_repeat('•', strlen($phone) - 6) . substr($phone, -2);
    }
}
