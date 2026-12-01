<?php

declare(strict_types=1);

use GopayGateway\Controller\ApiController;
use GopayGateway\Controller\QrController;
use GopayGateway\Domain\Enums\PaymentStatus;
use GopayGateway\Http\HttpException;
use GopayGateway\Service\WebhookService;
use GopayGateway\Service\WebhookUrlValidator;

final class ApiFlowTest extends AppTestCase
{
    public function testDocsPageIsAvailable(): void
    {
        $app = $this->makeApp();
        $response = $app->handle($this->request([], 'GET', [], ['REQUEST_URI' => '/docs']));

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Dokumentasi API', $response->body);
        self::assertStringContainsString('/create-qris', $response->body);
        self::assertStringContainsString('X-Gopay-Signature', $response->body);
    }

    public function testHealthEndpointIsPublic(): void
    {
        $app = $this->makeApp();
        $response = (new ApiController($app))->health();

        self::assertSame(200, $response->status);
        self::assertSame('OK', json_decode($response->body, true)['status']);
    }

    public function testCreateQrisRejectsMissingApiKey(): void
    {
        $app = $this->makeApp();
        $this->expectException(HttpException::class);

        (new ApiController($app))->createQris($this->request(['amount' => 25000]));
    }

    public function testCreateQrisPersistsDynamicCode(): void
    {
        $app = $this->makeApp();
        $seeded = $this->seedTenant($app);
        $response = (new ApiController($app))->createQris($this->request([
            'amount' => 25000,
            'api_key' => $seeded['apiKey'],
        ]));

        self::assertSame(200, $response->status);
        $data = json_decode($response->body, true)['data'];
        self::assertStringContainsString('010212', $data['qris_code']);
        self::assertStringContainsString('540525000', $data['qris_code']);
        self::assertSame(25000, $data['amount']);
        self::assertStringStartsWith('TRX-', $data['trx_id']);
        self::assertSame($data['qris_code'], $app->payments->find($data['qris_id'])?->qrisCode);
    }

    public function testTenantQrisTtlOverridesGlobalDefault(): void
    {
        $app = $this->makeApp();
        $seeded = $this->seedTenant($app);

        $default = $app->paymentService->createQris($seeded['tenant'], 25000, $app->qris);
        self::assertSame(300, $default->expiresAt->getTimestamp() - $default->createdAt->getTimestamp());

        $app->tenants->update($seeded['tenant']->id, ['qris_ttl_seconds' => 120]);
        $tenant = $app->tenants->find($seeded['tenant']->id);
        $custom = $app->paymentService->createQris($tenant, 25000, $app->qris);

        self::assertSame(120, $custom->expiresAt->getTimestamp() - $custom->createdAt->getTimestamp());

        $data = json_decode((new ApiController($app))->createQris($this->request([
            'amount' => 25000,
            'api_key' => $seeded['apiKey'],
        ]))->body, true)['data'];
        self::assertSame('2 menit', $data['expires_in']);
    }

    public function testPaymentClaimIsScopedByTrxId(): void
    {
        $fake = new FakeHttpClient();
        $app = $this->makeApp($fake);
        $seeded = $this->seedTenant($app);
        $app->sessions->store($seeded['tenant'], $seeded['tenant']->phoneNumber, [
            'access_token' => 'ACCESS',
            'refresh_token' => 'REFRESH',
        ]);
        $api = new ApiController($app);
        $tx = $this->transaction(25000, 'TX-DOUBLE');

        $fake->push(200, ['transactions' => []]);
        $fake->push(200, ['transactions' => [$tx]]);
        $fake->push(200, ['transactions' => [$tx]]);
        $fake->push(200, ['transactions' => [$tx]]);

        $base = ['amount' => 25000, 'api_key' => $seeded['apiKey'], 'startTime' => time() - 3600];

        $first = json_decode($api->checkPayment($this->request($base + ['trx_id' => 'TRX-A']))->body, true);
        self::assertFalse($first['paid']);

        $second = json_decode($api->checkPayment($this->request($base + ['trx_id' => 'TRX-A']))->body, true);
        self::assertTrue($second['paid']);
        self::assertSame('TX-DOUBLE', $second['transaction']['transaction_id']);

        $otherScope = json_decode($api->checkPayment($this->request($base + ['trx_id' => 'TRX-B']))->body, true);
        self::assertFalse($otherScope['paid']);

        $sameScope = json_decode($api->checkPayment($this->request($base + ['trx_id' => 'TRX-A']))->body, true);
        self::assertTrue($sameScope['paid']);
        self::assertSame('TX-DOUBLE', $sameScope['transaction']['transaction_id']);
    }

    public function testQrPageEmbedsValidAlpineConfigAndCloakRule(): void
    {
        $app = $this->makeApp();
        $seeded = $this->seedTenant($app);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $payment = $app->payments->create([
            'tenant_id' => $seeded['tenant']->id,
            'qris_id' => 'alpine-qr',
            'trx_id' => 'TRX-ALPINE',
            'amount' => 25000,
            'qris_code' => 'CODE',
            'created_at' => $now->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify('+5 minutes')->format('Y-m-d\TH:i:s\Z'),
        ]);

        $html = (new QrController($app))->show($this->request(), ['id' => $payment->qrisId])->body;

        self::assertStringContainsString("x-data='qrPage(", $html);
        self::assertMatchesRegularExpression('#/assets/app\.js\?v=\d+#', $html);
        self::assertMatchesRegularExpression('#/assets/alpine\.min\.js\?v=\d+#', $html);
        self::assertStringContainsString('[x-cloak]', $html);
        self::assertStringNotContainsString('class="topbar"', $html);
        self::assertLessThan(
            strpos($html, '/assets/alpine.min.js'),
            strpos($html, '/assets/app.js'),
            'app.js harus dimuat sebelum Alpine agar alpine:init tidak terlewat'
        );
        self::assertStringContainsString('Cek otomatis setiap 8 detik', $html);
        self::assertStringNotContainsString('toggleAuto(', $html);
        self::assertStringNotContainsString('type="checkbox"', $html);
        $appJs = (string) file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
        self::assertStringContainsString('icons: cfg.icons', $appJs);
        self::assertStringContainsString('setInterval(() => this.check(), 8000)', $appJs);
        self::assertStringContainsString('this.startAuto()', $appJs);
        self::assertStringNotContainsString('toggleAuto(', $appJs);
        preg_match("/x-data='qrPage\((.*)\)'/s", $html, $matches);
        self::assertArrayHasKey(1, $matches);
        $config = json_decode($matches[1], true);
        self::assertIsArray($config);
        self::assertSame('/api/qr-status/alpine-qr', $config['statusUrl']);
        self::assertGreaterThan(time() * 1000, $config['expiresAt']);
    }

    public function testQrStatusMarksPaidAndSignsWebhook(): void
    {
        $fake = new FakeHttpClient();
        $app = $this->makeApp($fake);
        $seeded = $this->seedTenant($app);
        $app->sessions->store($seeded['tenant'], $seeded['tenant']->phoneNumber, [
            'access_token' => 'ACCESS',
            'refresh_token' => 'REFRESH',
        ]);
        $app->tenants->update($seeded['tenant']->id, [
            'webhook_url' => 'https://example.test/hook',
            'webhook_secret' => 'super-secret-webhook-key',
            'webhook_enabled' => 1,
        ]);

        $created = json_decode((new ApiController($app))->createQris($this->request([
            'amount' => 50000,
            'api_key' => $seeded['apiKey'],
        ]))->body, true)['data'];

        $fake->push(200, ['transactions' => [$this->transaction(50000, 'TX-WEBHOOK')]]);
        $status = (new QrController($app))->status($this->request(), ['id' => $created['qris_id']]);
        $payload = json_decode($status->body, true);

        self::assertTrue($payload['paid']);
        self::assertSame('PAID', $payload['status']);
        self::assertSame(PaymentStatus::Paid, $app->payments->find($created['qris_id'])?->status);

        $deliveries = $app->webhookRepo->due();
        self::assertCount(1, $deliveries);
        $fake->push(200, ['ok' => true]);
        $validator = new WebhookUrlValidator(static fn (): array => ['93.184.216.34']);
        $webhooks = new WebhookService($app->config, $fake, $app->webhookRepo, $app->logger, $validator);
        self::assertTrue($webhooks->deliver($deliveries[0]));

        $calls = $fake->callsTo('example.test/hook');
        self::assertCount(1, $calls);
        $timestamp = $calls[0]['headers']['X-Gopay-Timestamp'];
        $expected = 'sha256=' . hash_hmac(
            'sha256',
            $timestamp . '.' . (string) $deliveries[0]['payload'],
            'super-secret-webhook-key'
        );
        self::assertSame($expected, $calls[0]['headers']['X-Gopay-Signature']);
        self::assertSame('payment.paid', $calls[0]['headers']['X-Gopay-Event']);
        self::assertFalse($calls[0]['follow_redirects']);
    }

    public function testTransactionsEndpointFormatsAndSums(): void
    {
        $fake = new FakeHttpClient();
        $app = $this->makeApp($fake);
        $seeded = $this->seedTenant($app);
        $app->sessions->store($seeded['tenant'], $seeded['tenant']->phoneNumber, [
            'access_token' => 'ACCESS',
            'refresh_token' => 'REFRESH',
        ]);

        $fake->push(200, ['transactions' => [
            $this->transaction(20000, 'TX-1'),
            $this->transaction(15000, 'TX-2'),
        ]]);
        $response = (new ApiController($app))->transactions($this->request([
            'api_key' => $seeded['apiKey'],
            'pageSize' => 20,
        ]));
        $data = json_decode($response->body, true);

        self::assertTrue($data['success']);
        self::assertSame('35000', $data['total_amount']);
        self::assertCount(2, $data['data']['transactions']);
        self::assertSame('GoPay', $data['data']['transactions'][0]['issuer']);
        self::assertSame('ORDER-TX-1', $data['data']['transactions'][0]['order_id']);
    }

    public function testVerifyIgnoresRefundAndCancelledTransactions(): void
    {
        $fake = new FakeHttpClient();
        $app = $this->makeApp($fake);
        $seeded = $this->seedTenant($app);
        $app->sessions->store($seeded['tenant'], $seeded['tenant']->phoneNumber, [
            'access_token' => 'ACCESS',
            'refresh_token' => 'REFRESH',
        ]);

        $refund = $this->transaction(25000, 'TX-REFUND');
        $refund['transaction_status'] = 'REFUND';
        $cancelled = $this->transaction(25000, 'TX-CANCELLED');
        $cancelled['transaction_status'] = 'CANCELLED';
        $settled = $this->transaction(25000, 'TX-SETTLED');
        $settled['transaction_status'] = 'SETTLEMENT';

        $fake->push(200, ['transactions' => [$refund, $cancelled, $settled]]);
        $response = (new ApiController($app))->checkPayment($this->request([
            'api_key' => $seeded['apiKey'],
            'amount' => 25000,
            'trx_id' => 'TRX-STATUS',
            'startTime' => time() - 3600,
        ]));

        $data = json_decode($response->body, true);
        self::assertTrue($data['paid']);
        self::assertSame('TX-SETTLED', $data['transaction']['transaction_id']);
        self::assertSame('settlement', $data['transaction']['status']);
        self::assertNull($app->claims->find($seeded['tenant']->id, 'TX-REFUND'));
        self::assertNull($app->claims->find($seeded['tenant']->id, 'TX-CANCELLED'));

        $verifyUrl = $fake->callsTo('merchant-analytics')[0]['url'];
        self::assertStringContainsString('statuses=SETTLEMENT%2CCAPTURE', $verifyUrl);
        self::assertStringNotContainsString('REFUND', $verifyUrl);
    }

    public function testTokenStatusWithoutSessionIsInvalid(): void
    {
        $app = $this->makeApp();
        $seeded = $this->seedTenant($app);

        $response = (new ApiController($app))->tokenStatus($this->request(['api_key' => $seeded['apiKey']]));
        $data = json_decode($response->body, true);

        self::assertFalse($data['success']);
        self::assertSame('invalid', $data['data']['token_status']);
    }

    public function testTokenStatusRefreshesExpiringSession(): void
    {
        $fake = new FakeHttpClient();
        $app = $this->makeApp($fake);
        $seeded = $this->seedTenant($app);
        $app->sessions->store($seeded['tenant'], $seeded['tenant']->phoneNumber, [
            'access_token' => 'EXPIRED_ACCESS',
            'refresh_token' => 'REFRESH_ME',
        ]);
        $app->sessionRepo->save($seeded['tenant']->id, [
            'phone_number' => $seeded['tenant']->phoneNumber,
            'access_token' => 'EXPIRED_ACCESS',
            'refresh_token' => 'REFRESH_ME',
            'cookie' => 'access_token=EXPIRED_ACCESS',
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 10),
        ]);

        $fake->push(200, ['access_token' => 'FRESH_ACCESS', 'refresh_token' => 'FRESH_REFRESH']);
        $response = (new ApiController($app))->tokenStatus($this->request(['api_key' => $seeded['apiKey']]));
        $data = json_decode($response->body, true);

        self::assertTrue($data['success']);
        self::assertSame('valid', $data['data']['token_status']);
        self::assertSame('FRESH_ACCESS', $app->sessionRepo->find($seeded['tenant']->id)?->accessToken);

        $refreshCalls = $fake->callsTo('goid/token');
        self::assertCount(1, $refreshCalls);
        self::assertSame('refresh_token', $refreshCalls[0]['body']['grant_type']);
    }

    public function testPaidQrPageShowsReceiptAndHidesPaymentFlow(): void
    {
        $app = $this->makeApp();
        $seeded = $this->seedTenant($app);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $payment = $app->payments->create([
            'tenant_id' => $seeded['tenant']->id,
            'qris_id' => 'paid-qr',
            'trx_id' => 'TRX-PAID',
            'amount' => 25000,
            'qris_code' => 'CODE',
            'created_at' => $now->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify('+5 minutes')->format('Y-m-d\TH:i:s\Z'),
        ]);
        $app->payments->markPaid('paid-qr', $this->transaction(25000, 'TX-PAID'));

        $html = (new QrController($app))->show($this->request(), ['id' => $payment->qrisId])->body;

        self::assertStringContainsString('Pembayaran Berhasil', $html);
        self::assertStringContainsString('class="receipt"', $html);
        self::assertStringContainsString('style="display:none"', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testExpiredQrPageHasNoScanableImage(): void
    {
        $app = $this->makeApp();
        $seeded = $this->seedTenant($app);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $payment = $app->payments->create([
            'tenant_id' => $seeded['tenant']->id,
            'qris_id' => 'dead-qr',
            'trx_id' => 'TRX-DEAD',
            'amount' => 10000,
            'qris_code' => 'CODE',
            'created_at' => $now->modify('-10 minutes')->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify('-1 minute')->format('Y-m-d\TH:i:s\Z'),
        ]);

        $qr = new QrController($app);
        $html = $qr->show($this->request(), ['id' => $payment->qrisId])->body;
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('QRIS Kedaluwarsa', $html);
        self::assertSame(410, $qr->show($this->request(['format' => 'raw']), ['id' => $payment->qrisId])->status);
    }

    public function testCheckPaymentRefusesExpiredQrScope(): void
    {
        $fake = new FakeHttpClient();
        $app = $this->makeApp($fake);
        $seeded = $this->seedTenant($app);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $app->payments->create([
            'tenant_id' => $seeded['tenant']->id,
            'qris_id' => 'scope-dead',
            'trx_id' => 'TRX-SCOPE-DEAD',
            'amount' => 10000,
            'qris_code' => 'CODE',
            'created_at' => $now->modify('-10 minutes')->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify('-1 minute')->format('Y-m-d\TH:i:s\Z'),
        ]);

        $response = (new ApiController($app))->checkPayment($this->request([
            'api_key' => $seeded['apiKey'],
            'amount' => 10000,
            'trx_id' => 'TRX-SCOPE-DEAD',
        ]));

        self::assertSame(410, $response->status);
        self::assertFalse(json_decode($response->body, true)['paid']);
        self::assertSame([], $fake->calls, 'Tidak boleh memanggil GoPay untuk QR kedaluwarsa');
    }

    public function testExpiredQrStillDetectsPaymentMadeJustBeforeExpiry(): void
    {
        $fake = new FakeHttpClient();
        $app = $this->makeApp($fake);
        $seeded = $this->seedTenant($app);
        $app->sessions->store($seeded['tenant'], $seeded['tenant']->phoneNumber, [
            'access_token' => 'ACCESS',
            'refresh_token' => 'REFRESH',
        ]);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $payment = $app->payments->create([
            'tenant_id' => $seeded['tenant']->id,
            'qris_id' => 'late-qr',
            'trx_id' => 'TRX-LATE',
            'amount' => 3000,
            'qris_code' => 'CODE',
            'created_at' => $now->modify('-10 minutes')->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify('-1 minute')->format('Y-m-d\TH:i:s\Z'),
        ]);

        $fake->push(200, ['transactions' => [$this->transaction(3000, 'TX-LATE')]]);
        $response = (new QrController($app))->status($this->request(), ['id' => $payment->qrisId]);
        $data = json_decode($response->body, true);

        self::assertTrue($data['paid']);
        self::assertSame('PAID', $data['status']);
        self::assertSame(\GopayGateway\Domain\Enums\PaymentStatus::Paid, $app->payments->find('late-qr')?->status);
    }

    public function testCronVerificationMarksRecentPendingPaymentPaid(): void
    {
        $fake = new FakeHttpClient();
        $app = $this->makeApp($fake);
        $seeded = $this->seedTenant($app);
        $app->sessions->store($seeded['tenant'], $seeded['tenant']->phoneNumber, [
            'access_token' => 'ACCESS',
            'refresh_token' => 'REFRESH',
        ]);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $payment = $app->payments->create([
            'tenant_id' => $seeded['tenant']->id,
            'qris_id' => 'cron-qr',
            'trx_id' => 'TRX-CRON',
            'amount' => 75000,
            'qris_code' => 'CODE',
            'created_at' => $now->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify('+5 minutes')->format('Y-m-d\TH:i:s\Z'),
        ]);

        $fake->push(200, ['transactions' => [$this->transaction(75000, 'TX-CRON')]]);
        $result = $app->paymentService->verifyPending();

        self::assertSame(1, $result['checked']);
        self::assertSame(1, $result['paid']);
        self::assertSame(\GopayGateway\Domain\Enums\PaymentStatus::Paid, $app->payments->find('cron-qr')?->status);
    }

    public function testExpiredQrGetsWebhookEvent(): void
    {
        $app = $this->makeApp();
        $seeded = $this->seedTenant($app);
        $app->tenants->update($seeded['tenant']->id, [
            'webhook_url' => 'https://example.test/hook',
            'webhook_secret' => 'another-secret-value',
            'webhook_enabled' => 1,
        ]);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $payment = $app->payments->create([
            'tenant_id' => $seeded['tenant']->id,
            'qris_id' => 'expired-qr',
            'trx_id' => 'TRX-EXPIRED',
            'amount' => 10000,
            'qris_code' => 'CODE',
            'created_at' => $now->modify('-10 minutes')->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify('-1 minute')->format('Y-m-d\TH:i:s\Z'),
        ]);

        $response = (new QrController($app))->status($this->request(), ['id' => $payment->qrisId]);
        $data = json_decode($response->body, true);

        self::assertSame('EXPIRED', $data['status']);
        self::assertSame(PaymentStatus::Expired, $app->payments->find('expired-qr')?->status);
        $deliveries = $app->webhookRepo->forTenant($seeded['tenant']->id);
        self::assertCount(1, $deliveries);
        self::assertSame('payment.expired', $deliveries[0]['event']);
    }
}
