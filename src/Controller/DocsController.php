<?php

declare(strict_types=1);

namespace GopayGateway\Controller;

use GopayGateway\App;
use GopayGateway\Http\Response;

final class DocsController
{
    public function __construct(private readonly App $app)
    {
    }

    public function index(): Response
    {
        return Response::html($this->app->view->render('docs', [
            'baseUrl' => $this->app->config->string('base_url') ?: 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
        ], 'Dokumentasi API'));
    }
}
