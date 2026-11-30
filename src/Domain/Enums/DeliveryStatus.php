<?php

declare(strict_types=1);

namespace GopayGateway\Domain\Enums;

enum DeliveryStatus: string
{
    case Pending = 'PENDING';
    case Success = 'SUCCESS';
    case Failed = 'FAILED';
}
