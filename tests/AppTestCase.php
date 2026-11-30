<?php

declare(strict_types=1);

use GopayGateway\App;
use GopayGateway\Database\Migrator;
use GopayGateway\Http\Request;
use GopayGateway\Support\Config;
use PHPUnit\Framework\TestCase;

abstract class AppTestCase extends TestCase
{
    /** @var list<string> */
    private array $dbPaths = [];

    protected function makeApp(?FakeHttpClient $http = null): App
    {
        $path = sys_get_temp_dir() . '/gopay-test-' . bin2hex(random_bytes(8)) . '.sqlite';
        $this->dbPaths[] = $path;
        putenv('DB_PATH=' . $path);
        $_ENV['DB_PATH'] = $path;
        $_SERVER['DB_PATH'] = $path;

        $app = new App($http ?? new FakeHttpClient());
        (new Migrator($app->database))->migrate();

        return $app;
    }

    protected function request(array $get = [], string $method = 'GET', array $post = [], array $server = []): Request
    {
        $_GET = $get;
        $_POST = $post;
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = '/';
        foreach ($server as $key => $value) {
            $_SERVER[$key] = $value;
        }

        return new Request('http://localhost');
    }

    protected function seedTenant(App $app, string $apiKey = 'gpay_test_key_123456'): array
    {
        static $index = 0;
        $index++;

        return [
            'apiKey' => $apiKey,
            'tenant' => $app->tenants->create([
                'name' => 'Tenant ' . $index,
                'slug' => 'tenant-' . $index,
                'phone_number' => '62' . (81000000000 + $index),
                'api_key_hash' => hash('sha256', $apiKey),
                'api_key_prefix' => substr($apiKey, 0, 12),
                'qris_static' => self::STATIC_QRIS,
                'merchant_id' => 'MERCH' . $index,
            ]),
        ];
    }

    protected function transaction(int $amount, string $id, string $time = 'now'): array
    {
        return [
            'id' => $id,
            'order_id' => 'ORDER-' . $id,
            // GoPay merchant-analytics returns minor units (sen).
            'gross_amount' => $amount * 100,
            'transaction_status' => 'SETTLEMENT',
            'transaction_time' => (new DateTimeImmutable($time, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'),
            'qris_provider_aspi_issuer' => 'GoPay',
            'payment_type' => 'QRIS',
        ];
    }

    protected function tearDown(): void
    {
        foreach ($this->dbPaths as $path) {
            foreach ([$path, $path . '-wal', $path . '-shm'] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
        $this->dbPaths = [];
        $_GET = [];
        $_POST = [];
        parent::tearDown();
    }

    public const STATIC_QRIS = '0002010102115204000053033605802ID5909TESTMERCH6007JAKARTA63042D72';
}
