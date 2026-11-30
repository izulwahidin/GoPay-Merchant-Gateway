<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use GopayGateway\Repository\LogRepository;

final class ActivityLogger
{
    public function __construct(private readonly LogRepository $logs)
    {
    }

    public function info(?int $tenantId, string $message, ?array $context = null): void
    {
        $this->logs->append($tenantId, 'INFO', $message, $context);
    }

    public function warning(?int $tenantId, string $message, ?array $context = null): void
    {
        $this->logs->append($tenantId, 'WARNING', $message, $context);
    }

    public function error(?int $tenantId, string $message, ?array $context = null): void
    {
        $this->logs->append($tenantId, 'ERROR', $message, $context);
    }

    public function success(?int $tenantId, string $message, ?array $context = null): void
    {
        $this->logs->append($tenantId, 'SUCCESS', $message, $context);
    }
}
