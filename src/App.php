<?php

declare(strict_types=1);

namespace GopayGateway;

use GopayGateway\Controller\ApiController;
use GopayGateway\Controller\AuthController;
use GopayGateway\Controller\DocsController;
use GopayGateway\Controller\HomeController;
use GopayGateway\Controller\QrController;
use GopayGateway\Controller\TenantController;
use GopayGateway\Database\Database;
use GopayGateway\Database\Migrator;
use GopayGateway\Http\HttpClient;
use GopayGateway\Http\HttpClientInterface;
use GopayGateway\Http\HttpException;
use GopayGateway\Http\Request;
use GopayGateway\Http\Response;
use GopayGateway\Http\Router;
use GopayGateway\Repository\ClaimRepository;
use GopayGateway\Repository\LogRepository;
use GopayGateway\Repository\OtpRepository;
use GopayGateway\Repository\PaymentRepository;
use GopayGateway\Repository\SessionRepository;
use GopayGateway\Repository\TenantRepository;
use GopayGateway\Repository\WebhookRepository;
use GopayGateway\Service\ActivityLogger;
use GopayGateway\Service\GobizService;
use GopayGateway\Service\PaymentService;
use GopayGateway\Service\QrisService;
use GopayGateway\Service\RateLimiter;
use GopayGateway\Service\SessionService;
use GopayGateway\Service\WebAuth;
use GopayGateway\Service\WebhookUrlValidator;
use GopayGateway\Service\WebhookService;
use GopayGateway\Support\Config;
use GopayGateway\Support\Env;
use GopayGateway\View\View;
use Throwable;

/** Composition root: wires dependencies and declares routes. */
final class App
{
    public readonly Config $config;
    public readonly Database $database;
    public readonly HttpClientInterface $http;
    public readonly TenantRepository $tenants;
    public readonly SessionRepository $sessionRepo;
    public readonly OtpRepository $otp;
    public readonly PaymentRepository $payments;
    public readonly ClaimRepository $claims;
    public readonly WebhookRepository $webhookRepo;
    public readonly LogRepository $logs;
    public readonly QrisService $qris;
    public readonly GobizService $gobiz;
    public readonly ActivityLogger $logger;
    public readonly SessionService $sessions;
    public readonly WebhookService $webhooks;
    public readonly WebhookUrlValidator $webhookValidator;
    public readonly RateLimiter $rateLimiter;
    public readonly PaymentService $paymentService;
    public readonly WebAuth $auth;
    public readonly View $view;
    public readonly Router $router;

    public function __construct(?HttpClientInterface $http = null)
    {
        Env::load(dirname(__DIR__) . '/.env');
        /** @var array<string, mixed> $settings */
        $settings = require dirname(__DIR__) . '/config/app.php';
        $this->config = new Config($settings);
        date_default_timezone_set($this->config->string('timezone', 'Asia/Jakarta'));

        $this->database = new Database($this->config->string('db_path'));
        // Idempotent: migrations are tracked in schema_migrations, so this is
        // safe on every request and prevents "no such table" on a fresh DB.
        (new Migrator($this->database))->migrate();
        $this->http = $http ?? new HttpClient(15);

        $this->tenants = new TenantRepository($this->database);
        $this->sessionRepo = new SessionRepository($this->database);
        $this->otp = new OtpRepository($this->database);
        $this->payments = new PaymentRepository($this->database);
        $this->claims = new ClaimRepository($this->database);
        $this->webhookRepo = new WebhookRepository($this->database);
        $this->logs = new LogRepository($this->database);

        $this->qris = new QrisService();
        $this->gobiz = new GobizService($this->config, $this->http);
        $this->logger = new ActivityLogger($this->logs);
        $this->sessions = new SessionService($this->config, $this->sessionRepo, $this->gobiz, $this->logger);
        $this->webhookValidator = new WebhookUrlValidator();
        $this->rateLimiter = new RateLimiter($this->database);
        $this->webhooks = new WebhookService(
            $this->config,
            $this->http,
            $this->webhookRepo,
            $this->logger,
            $this->webhookValidator
        );
        $this->paymentService = new PaymentService(
            $this->config,
            $this->http,
            $this->tenants,
            $this->sessions,
            $this->payments,
            $this->claims,
            $this->webhooks,
            $this->logger
        );

        $this->auth = new WebAuth($this->config, $this->tenants, $this->isTrustedProxy());
        $this->view = new View($this->auth);
        $this->router = $this->buildRouter();
    }

    public function isTrustedProxy(): bool
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        /** @var list<string> $proxies */
        $proxies = $this->config->get('trusted_proxies', []);

        return $remote !== '' && in_array($remote, $proxies, true);
    }

    public function handle(Request $request): Response
    {
        $this->auth->start();
        try {
            return $this->router->dispatch($request);
        } catch (HttpException $exception) {
            return $this->errorResponse($request, $exception->getCode(), $exception->getMessage());
        } catch (Throwable $exception) {
            error_log('[GoPayGateway] ' . $exception->getMessage());

            return $this->errorResponse($request, 500, 'Terjadi kesalahan pada server.');
        }
    }

    private function errorResponse(Request $request, int $status, string $message): Response
    {
        $isApi = str_starts_with($request->path(), '/api/')
            || in_array($request->path(), ['/token-status', '/create-qris', '/check-payment', '/transactions', '/transactions/all'], true);

        if ($isApi) {
            return Response::json(['success' => false, 'message' => $message], $status);
        }
        if ($status === 401) {
            return Response::redirect('/login');
        }

        return Response::html($this->view->render('error', ['error' => $message], 'Error'), $status);
    }

    private function buildRouter(): Router
    {
        $router = new Router();
        $home = new HomeController($this);
        $docs = new DocsController($this);
        $auth = new AuthController($this);
        $tenant = new TenantController($this);
        $api = new ApiController($this);
        $qr = new QrController($this);

        $router->get('/', $home->index(...));
        $router->get('/docs', $docs->index(...));
        $router->get('/health', $api->health(...));
        $router->get('/api/health', $api->apiHealth(...));

        $router->get('/register', $tenant->showRegister(...));
        $router->post('/register', $tenant->register(...));
        $router->get('/login', $auth->showLogin(...));
        $router->post('/login/request', $auth->requestOtp(...));
        $router->post('/login/verify', $auth->verifyOtp(...));
        $router->post('/logout', $auth->logout(...));

        $router->get('/dashboard', $tenant->dashboard(...));
        $router->get('/dashboard/payments', $tenant->payments(...));
        $router->get('/dashboard/settings', $tenant->settings(...));
        $router->post('/dashboard/settings', $tenant->saveSettings(...));
        $router->get('/dashboard/webhooks', $tenant->webhooks(...));
        $router->post('/dashboard/webhooks/save', $tenant->saveWebhook(...));
        $router->post('/dashboard/webhooks/test', $tenant->testWebhook(...));
        $router->post('/dashboard/api-key/rotate', $tenant->rotateKey(...));
        $router->post('/dashboard/session/disconnect', $tenant->disconnect(...));
        $router->post('/dashboard/session/refresh', $tenant->refreshSession(...));
        $router->get('/dashboard/logs', $tenant->logs(...));

        $router->get('/token-status', $api->tokenStatus(...));
        $router->any('/create-qris', $api->createQris(...));
        $router->any('/check-payment', $api->checkPayment(...));
        $router->get('/transactions', $api->transactions(...));
        $router->get('/transactions/all', $api->transactionsAll(...));
        $router->get('/api/logs', $api->logs(...));

        $router->get('/qr/{id}', $qr->show(...));
        $router->get('/api/qr-status/{id}', $qr->status(...));

        return $router;
    }
}
