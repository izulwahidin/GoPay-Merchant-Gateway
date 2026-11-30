<?php

declare(strict_types=1);

namespace GopayGateway\Domain\Enums;

enum PaymentStatus: string
{
    case Pending = 'PENDING';
    case Paid = 'PAID';
    case Expired = 'EXPIRED';
}
