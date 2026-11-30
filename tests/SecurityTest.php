<?php

declare(strict_types=1);

use GopayGateway\Controller\QrController;
use GopayGateway\Controller\TenantController;
use GopayGateway\Service\QrisService;
use GopayGateway\Database\Database;
use GopayGateway\Http\HttpException;
use GopayGateway\Http\Request;
use GopayGateway\Http\Response;
use GopayGateway\Service\WebhookUrlValidator;
use PHPUnit\Framework\Attributes\DataProvider;

final class SecurityTest extends AppTestCase
{
    public function testRegistrationRejectsDynamicQrisWithInlineError(): void
    {
        $app = $this->makeApp();
        $app->auth->start();
        $qris = new QrisService();
        $dynamic = str_replace('010211', '010212', AppTestCase::STATIC_QRIS);
        $dynamic = substr($dynamic, 0, -4) . $qris->crc16(substr($dynamic, 0, -4));

        $response = (new TenantController($app))->register($this->request([], 'POST', [
            '_csrf' => $app->auth->csrfToken(),
            'name' => 'Tenant Dinamis',
            'phone' => '081234567899',
            'qris_static' => $dynamic,
        ]));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('QRIS dinamis', $response->body);
        self::assertStringContainsString('aria-invalid="true"', $response->body);
    }

    public function testDatabaseFileIsCreatedWithPrivatePermissions(): void
    {
        // Windows chmod() ignores POSIX mode bits (fileperms() reports 0666),
        // so this assertion only means something on Unix — including the
        // FreeBSD shared host used in production.
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('POSIX permission bits are not supported on Windows.');
        }

        $path = sys_get_temp_dir() . '/gopay-perm-' . bin2hex(random_bytes(6)) . '.sqlite';
        (new Database($path))->pdo();

        self::assertSame(0600, fileperms($path) & 0777);
        @unlink($path);
    }

    public function testDatabaseInsidePublicDirIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        new Database(dirname(__DIR__) . '/public/data/gateway.sqlite');
    }

    public function testRateLimiterBlocksAfterLimitAndResetsWindow(): void
    {
        $app = $this->makeApp();
        $limiter = $app->rateLimiter;

        self::assertTrue($limiter->hit('test:bucket', 2, 60));
        self::assertTrue($limiter->hit('test:bucket', 2, 60));
        self::assertFalse($limiter->hit('test:bucket', 2, 60));

        $limiter->reset('test:bucket');
        self::assertTrue($limiter->hit('test:bucket', 2, 60));
    }

    public function testWebhookValidatorAcceptsPublicHttpsUrl(): void
    {
        $validator = new WebhookUrlValidator(static fn (): array => ['93.184.216.34']);
        $validator->validate('https://example.com/hooks/gopay');

        self::assertTrue(true);
    }

    /** @return list<array{string, string}> */
    public static function badWebhookUrls(): array
    {
        return [
            ['http://127.0.0.1/admin', 'loopback'],
            ['http://192.168.10.5/hook', 'private'],
            ['http://10.1.2.3/hook', 'private'],
            ['http://169.254.169.254/latest/meta-data', 'metadata'],
            ['http://172.16.0.1/hook', 'private'],
            ['file:///etc/passwd', 'scheme'],
            ['https://user:pass@example.com/hook', 'credentials'],
            ['https://example.com:8443/hook', 'port'],
            ['http://localhost/hook', 'localhost'],
        ];
    }

    #[DataProvider('badWebhookUrls')]
    public function testWebhookValidatorRejectsInternalTargets(string $url, string $reason): void
    {
        $validator = new WebhookUrlValidator(static fn (string $host): array => $host === 'localhost'
            ? ['127.0.0.1']
            : ['93.184.216.34']);
        $this->expectException(HttpException::class);

        $validator->validate($url);
    }

    public function testSecurityHeadersArePresent(): void
    {
        $headers = Response::securityHeaders();

        self::assertSame('nosniff', $headers['X-Content-Type-Options']);
        self::assertSame('DENY', $headers['X-Frame-Options']);
        self::assertStringContainsString("frame-ancestors 'none'", $headers['Content-Security-Policy']);
        // Alpine needs eval for its inline directives.
        self::assertStringContainsString("'unsafe-eval'", $headers['Content-Security-Policy']);
        self::assertArrayHasKey('Referrer-Policy', $headers);
    }

    public function testForwardedHostIsIgnoredUnlessProxyTrusted(): void
    {
        $_SERVER['HTTP_HOST'] = 'gopay.example.com';
        $_SERVER['HTTP_X_FORWARDED_HOST'] = 'evil.test';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

        $request = new Request('');
        self::assertSame('http://gopay.example.com', $request->baseUrl());

        $trusted = new Request('', true);
        self::assertSame('https://evil.test', $trusted->baseUrl());
    }

    public function testHostHeaderInjectionFallsBackToLocalhost(): void
    {
        $_SERVER['HTTP_HOST'] = "evil.test/redirect?to=https://attacker.test";
        $request = new Request('');

        self::assertSame('http://localhost', $request->baseUrl());
    }

    public function testClientIpComesFromRemoteAddrWhenProxyUntrusted(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.0.0.9';

        self::assertSame('203.0.113.10', (new Request(''))->ip());
        self::assertSame('10.0.0.9', (new Request('', true))->ip());
    }

    public function testWebhookSecretIsSafelyEmbeddedInAlpineExpression(): void
    {
        $app = $this->makeApp();
        $tenant = $this->seedTenant($app)['tenant'];
        $app->tenants->update($tenant->id, ['webhook_secret' => 'a"b']);
        $tenant = $app->tenants->find($tenant->id);

        $html = $app->view->renderStandalone('settings', [
            'tenant' => $tenant,
            'csrf' => 'csrf-token',
        ]);

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $nodes = (new DOMXPath($document))->query('//section[contains(@x-data, "secret:")]');
        self::assertSame(1, $nodes->length);

        // A raw json_encode() here closes the double-quoted HTML attribute and
        // leaves Alpine with the truncated expression `{ secret: "`.
        self::assertMatchesRegularExpression(
            '/secret: "(?:[^"\\\\]|\\\\.)*", visible: false, testing: false \}$/',
            $nodes->item(0)->getAttribute('x-data')
        );
    }

    public function testPublicQrStatusIsRateLimited(): void
    {
        $app = $this->makeApp();
        $seeded = $this->seedTenant($app);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $payment = $app->payments->create([
            'tenant_id' => $seeded['tenant']->id,
            'qris_id' => 'rl-qr',
            'trx_id' => 'TRX-RL',
            'amount' => 10000,
            'qris_code' => 'CODE',
            'created_at' => $now->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify('+5 minutes')->format('Y-m-d\TH:i:s\Z'),
        ]);

        $controller = new QrController($app);
        for ($i = 0; $i < 30; $i++) {
            $response = $controller->status($this->request([], 'GET', [], [
                'REMOTE_ADDR' => '203.0.113.20',
            ]), ['id' => $payment->qrisId]);
            self::assertNotSame(429, $response->status);
        }

        $blocked = $controller->status($this->request([], 'GET', [], [
            'REMOTE_ADDR' => '203.0.113.20',
        ]), ['id' => $payment->qrisId]);
        self::assertSame(429, $blocked->status);
        self::assertSame('RATE_LIMITED', json_decode($blocked->body, true)['status']);
    }
}
