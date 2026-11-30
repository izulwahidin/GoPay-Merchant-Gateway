<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GopayGateway\App;
use GopayGateway\Service\GobizAppVersion;

$app = new App();
$version = new GobizAppVersion($app->http, $app->config->string('cache_dir'));
$before = $version->get();
$after = $version->refresh();

echo "GOBIZ_APP_VERSION: {$before} -> {$after}\n";
