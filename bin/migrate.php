<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GopayGateway\App;
use GopayGateway\Database\Migrator;

$app = new App();
$applied = (new Migrator($app->database))->migrate();

if ($applied === []) {
    echo "Database sudah mutakhir.\n";
    exit(0);
}

foreach ($applied as $version) {
    echo "Migrasi diterapkan: {$version}\n";
}
