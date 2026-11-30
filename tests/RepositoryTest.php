<?php

declare(strict_types=1);

use GopayGateway\Domain\Enums\DeliveryStatus;
use GopayGateway\Domain\Enums\PaymentStatus;

final class RepositoryTest extends AppTestCase
{
    public function testTenantCanBeFoundByApiKeyHashAndPhone(): void
    {
        $app = $this->makeApp();
        $seeded = $this->seedTenant($app);
        $key = $seeded['apiKey'];

        $byHash = $app->tenants->findByApiKeyHash(hash('sha256', $key));
        self::assertNotNull($byHash);
        self::assertSame($seeded['tenant']->id, $byHash->id);

        $byPhone = $app->tenants->findByPhone($seeded['tenant']->phoneNumber);
        self::assertNotNull($byPhone);
        self::assertSame($seeded['tenant']->id, $byPhone->id);

        self::assertNull($app->tenants->findByApiKeyHash(hash('sha256', 'wrong-key')));
    }

    public function testTenantUpdatesPersist(): void
    {
        $app = $this->makeApp();
        $tenant = $this->seedTenant($app)['tenant'];

        $app->tenants->update($tenant->id, ['merchant_id' => 'NEW-MERCHANT', 'webhook_enabled' => 1]);
        $updated = $app->tenants->find($tenant->id);

        self::assertSame('NEW-MERCHANT', $updated?->merchantId);
        self::assertTrue($updated?->webhookEnabled ?? false);
    }

    public function testSessionSaveUpsertsAndExposesExpiry(): void
    {
        $app = $this->makeApp();
        $tenant = $this->seedTenant($app)['tenant'];

        $session = $app->sessionRepo->save($tenant->id, [
            'phone_number' => $tenant->phoneNumber,
            'access_token' => 'OLD',
            'refresh_token' => 'REFRESH',
            'cookie' => 'access_token=OLD',
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
        ]);
        self::assertSame('OLD', $session->accessToken);

        $updated = $app->sessionRepo->save($tenant->id, [
            'phone_number' => $tenant->phoneNumber,
            'access_token' => 'NEW',
            'refresh_token' => 'REFRESH',
            'cookie' => 'access_token=NEW',
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
        ]);
        self::assertSame($session->id, $updated->id);
        self::assertSame('NEW', $app->sessionRepo->find($tenant->id)?->accessToken);
        self::assertFalse($updated->isExpiring(60));
        self::assertTrue($updated->isExpiring(7200));
    }

    public function testPaymentLifecycleAndExpiryQuery(): void
    {
        $app = $this->makeApp();
        $tenant = $this->seedTenant($app)['tenant'];
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $payment = $app->payments->create([
            'tenant_id' => $tenant->id,
            'qris_id' => 'qris-1',
            'trx_id' => 'TRX-1',
            'amount' => 25000,
            'qris_code' => 'QRCODE',
            'created_at' => $now->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $now->modify('-1 second')->format('Y-m-d\TH:i:s\Z'),
        ]);

        self::assertSame(PaymentStatus::Pending, $payment->status);
        self::assertSame(PaymentStatus::Expired, $payment->effectiveStatus());
        self::assertStringContainsString(
            'effectiveStatus()',
            (string) file_get_contents(dirname(__DIR__) . '/src/View/templates/payments.php')
        );
        self::assertCount(1, $app->payments->expiring());

        self::assertTrue($app->payments->markPaid('qris-1', ['id' => 'TX1']));
        self::assertSame(PaymentStatus::Paid, $app->payments->find('qris-1')?->status);
        self::assertSame(25000, $app->payments->sumPaidForTenant($tenant->id));
        self::assertSame(1, $app->payments->countForTenant($tenant->id, PaymentStatus::Paid));

        self::assertCount(0, $app->payments->expiring());
    }

    public function testClaimIsUniquePerTenantAndTransaction(): void
    {
        $app = $this->makeApp();
        $tenant = $this->seedTenant($app)['tenant'];

        $first = $app->claims->claim($tenant->id, 'TX-UNIQUE', 'SCOPE-A', 1, ['id' => 'TX-UNIQUE']);
        $second = $app->claims->claim($tenant->id, 'TX-UNIQUE', 'SCOPE-B', 2, ['id' => 'TX-UNIQUE']);

        self::assertNotNull($first);
        self::assertNull($second);
        self::assertSame('SCOPE-A', $app->claims->find($tenant->id, 'TX-UNIQUE')['scope_id']);
    }

    public function testWebhookQueueOrdersByDueTimeAndTracksDelivery(): void
    {
        $app = $this->makeApp();
        $tenant = $this->seedTenant($app)['tenant'];

        $delivery = $app->webhookRepo->enqueue($tenant->id, 'payment.paid', ['amount' => 1000], 'https://example.test/hook', 'secret');
        self::assertSame(DeliveryStatus::Pending->value, $delivery['status']);
        self::assertCount(1, $app->webhookRepo->due());

        $app->webhookRepo->update((int) $delivery['id'], ['status' => DeliveryStatus::Success->value, 'response_code' => 200]);
        self::assertCount(0, $app->webhookRepo->due());
        self::assertSame(200, $app->webhookRepo->find((int) $delivery['id'])['response_code']);
    }

    public function testLogsAreScopedToTenant(): void
    {
        $app = $this->makeApp();
        $first = $this->seedTenant($app, 'key-one')['tenant'];
        $second = $this->seedTenant($app, 'key-two')['tenant'];

        $app->logger->info($first->id, 'Pesan tenant satu');
        $app->logger->error($second->id, 'Pesan tenant dua');

        $firstLogs = $app->logs->latest($first->id, 10);
        self::assertCount(1, $firstLogs);
        self::assertSame('Pesan tenant satu', $firstLogs[0]['message']);
        self::assertCount(2, $app->logs->latest(null, 10));
    }
}
