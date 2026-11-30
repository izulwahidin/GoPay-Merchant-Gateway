<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GopayGateway\App;
use GopayGateway\Http\Request;

$app = new App();
$request = new Request($app->config->string('base_url'), $app->isTrustedProxy());

$app->handle($request)->send();
