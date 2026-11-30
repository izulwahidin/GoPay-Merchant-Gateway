<?php

declare(strict_types=1);

namespace GopayGateway\Controller;

use GopayGateway\App;
use GopayGateway\Domain\Enums\PaymentStatus;
use GopayGateway\Http\HttpException;
use GopayGateway\Http\Request;
use GopayGateway\Http\Response;

final class QrController
{
    public function __construct(private readonly App $app)
    {
    }

    public function show(Request $request, array $params): Response
    {
        $payment = $this->app->payments->find($params['id'] ?? '');
        if ($payment === null) {
            return Response::html(
                $this->app->view->render('error', ['error' => 'QRIS tidak ditemukan'], 'QRIS Tidak Ditemukan'),
                404
            );
        }

        $expired = $payment->isExpired() || $payment->status === PaymentStatus::Expired;
        $paid = $payment->status === PaymentStatus::Paid;
        $imageUrl = $this->imageUrl($payment->qrisCode);
        if ($request->input('format') === 'raw' || $request->input('raw') === '1') {
            if ($expired || $paid) {
                return Response::text($paid ? 'QRIS sudah dibayar' : 'QRIS Kedaluwarsa', 410);
            }
            if ($imageUrl === '') {
                return Response::text('Generator QR tidak tersedia', 500);
            }

            return Response::redirect($imageUrl);
        }

        $tenant = $this->app->tenants->find($payment->tenantId);

        return Response::html($this->app->view->renderStandalone('qr', [
            'formattedAmount' => money_idr($payment->amount),
            'qrImageUrl' => $imageUrl !== '' ? $imageUrl : '/qr/' . $payment->qrisId . '/image',
            'expiresTimestamp' => $payment->expiresAt->getTimestamp(),
            'statusUrl' => '/api/qr-status/' . $payment->qrisId,
            'merchantName' => $tenant?->outletName ?? $tenant?->name ?? '',
            'trxId' => $payment->trxId,
            'expired' => $expired,
            'paid' => $paid,
            'transaction' => $payment->transaction,
        ]));
    }

    public function status(Request $request, array $params): Response
    {
        $bucket = 'qr_status:' . $request->ip() . ':' . ($params['id'] ?? '');
        if (!$this->app->rateLimiter->hit($bucket, 30, 60)) {
            return Response::json([
                'success' => false,
                'paid' => false,
                'status' => 'RATE_LIMITED',
                'message' => 'Terlalu banyak pengecekan status. Coba beberapa saat lagi.',
            ], 429);
        }

        $payment = $this->app->payments->find($params['id'] ?? '');
        if ($payment === null) {
            return Response::json([
                'success' => false,
                'status' => 'NOT_FOUND',
                'message' => 'QRIS tidak ditemukan',
            ], 404);
        }

        if ($payment->status->value === 'PAID') {
            return Response::json([
                'success' => true,
                'paid' => true,
                'status' => 'PAID',
                'transaction' => $payment->transaction,
            ]);
        }

        if ($payment->isExpired()) {
            $tenant = $this->app->tenants->find($payment->tenantId);
            if ($tenant !== null) {
                // Final chance: the buyer may have paid just before expiry.
                try {
                    $late = $this->app->paymentService->verify(
                        $tenant,
                        $payment->amount,
                        $payment->createdAt->format(DATE_ATOM),
                        $payment->trxId,
                        $request->userAgent(),
                        $payment->id,
                        true
                    );
                    if ($late !== null) {
                        return Response::json([
                            'success' => true,
                            'paid' => true,
                            'status' => 'PAID',
                            'transaction' => $late,
                        ]);
                    }
                } catch (\Throwable $exception) {
                    $this->app->logger->warning($tenant->id, 'Final check gagal: ' . $exception->getMessage());
                }
                $this->app->paymentService->expire($tenant, $payment);
            }

            return Response::json([
                'success' => false,
                'paid' => false,
                'status' => 'EXPIRED',
                'message' => 'QRIS sudah kedaluwarsa',
            ]);
        }

        $tenant = $this->app->tenants->find($payment->tenantId);
        if ($tenant === null) {
            throw HttpException::serverError('Tenant tidak ditemukan');
        }

        try {
            $matched = $this->app->paymentService->verify(
                $tenant,
                $payment->amount,
                $payment->createdAt->format(DATE_ATOM),
                $payment->trxId,
                $request->userAgent(),
                $payment->id
            );
        } catch (\Throwable $exception) {
            return Response::json([
                'success' => false,
                'paid' => false,
                'status' => 'PENDING',
                'message' => $exception->getMessage(),
            ]);
        }

        if ($matched !== null) {
            return Response::json([
                'success' => true,
                'paid' => true,
                'status' => 'PAID',
                'transaction' => $matched,
            ]);
        }

        return Response::json([
            'success' => true,
            'paid' => false,
            'status' => 'PENDING',
            'message' => 'Belum ada pembayaran masuk',
        ]);
    }

    private function imageUrl(string $qrisCode): string
    {
        $provider = trim($this->app->config->string('qr_image_provider'));
        if ($provider === '') {
            return '';
        }

        return $provider . rawurlencode($qrisCode);
    }
}
