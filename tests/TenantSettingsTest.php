<?php

declare(strict_types=1);

use GopayGateway\Controller\TenantController;

final class TenantSettingsTest extends AppTestCase
{
    public function testTenantCanSetAndClearQrisTtl(): void
    {
        $app = $this->makeApp();
        $app->auth->start();
        $tenant = $this->seedTenant($app)['tenant'];
        $app->auth->login($tenant);
        $controller = new TenantController($app);

        $saved = $controller->saveSettings($this->request([], 'POST', $this->settings($app, 15)));
        self::assertSame(302, $saved->status);
        self::assertSame(900, $app->tenants->find($tenant->id)->qrisTtlSeconds);

        $cleared = $controller->saveSettings($this->request([], 'POST', $this->settings($app, '')));
        self::assertSame(302, $cleared->status);
        self::assertNull($app->tenants->find($tenant->id)->qrisTtlSeconds);
    }

    public function testTenantQrisTtlIsValidated(): void
    {
        $app = $this->makeApp();
        $app->auth->start();
        $tenant = $this->seedTenant($app)['tenant'];
        $app->auth->login($tenant);

        $response = (new TenantController($app))->saveSettings($this->request([], 'POST', $this->settings($app, 61)));

        self::assertSame(400, $response->status);
        self::assertStringContainsString('Masa berlaku QRIS', $response->body);
        self::assertNull($app->tenants->find($tenant->id)->qrisTtlSeconds);
    }

    /** @return array<string, string> */
    private function settings(GopayGateway\App $app, int|string $minutes): array
    {
        return [
            '_csrf' => $app->auth->csrfToken(),
            'name' => 'Tenant TTL',
            'qris_static' => self::STATIC_QRIS,
            'merchant_id' => 'MERCH-TTL',
            'qris_ttl_minutes' => (string) $minutes,
        ];
    }
}
