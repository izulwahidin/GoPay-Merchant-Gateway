<?php

declare(strict_types=1);

use GopayGateway\Controller\TenantController;

final class WebhookTest extends AppTestCase
{
    public function testTestButtonEndpointSendsSignedWebhookImmediately(): void
    {
        $http = new FakeHttpClient();
        $http->push(200, '{}');
        $app = $this->makeApp($http);
        $app->auth->start();

        $tenant = $this->seedTenant($app)['tenant'];
        $app->tenants->update($tenant->id, [
            'webhook_url' => 'https://93.184.216.34/hooks/gopay',
            'webhook_secret' => str_repeat('s', 24),
            'webhook_enabled' => 1,
        ]);
        $tenant = $app->tenants->find($tenant->id);
        $app->auth->login($tenant);

        $response = (new TenantController($app))->testWebhook($this->request([], 'POST', [
            '_csrf' => $app->auth->csrfToken(),
        ]));

        self::assertSame(302, $response->status);

        $calls = $http->callsTo('93.184.216.34');
        self::assertCount(1, $calls);
        self::assertSame('POST', $calls[0]['method']);
        self::assertFalse($calls[0]['follow_redirects']);
        self::assertArrayHasKey('X-Gopay-Signature', $calls[0]['headers']);
        self::assertSame('webhook.test', json_decode((string) $calls[0]['body'], true)['event']);
    }
}
