<?php

declare(strict_types=1);

namespace GopayGateway\Controller;

use GopayGateway\App;
use GopayGateway\Http\Request;
use GopayGateway\Http\Response;

final class HomeController
{
    public function __construct(private readonly App $app)
    {
    }

    public function index(): Response
    {
        return Response::html($this->app->view->render('home', [], 'GoPay Merchant Gateway'));
    }
}
