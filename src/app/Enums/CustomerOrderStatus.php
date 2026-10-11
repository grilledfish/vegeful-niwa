<?php

namespace App\Enums;

enum CustomerOrderStatus: string
{
    case PaymentPending = 'PAYMENT_PENDING';
    case Paid = 'PAID';
    case Accepted = 'ACCEPTED';
    case Preparing = 'PREPARING';
    case Ready = 'READY';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';
    case Expired = 'EXPIRED';
    case Refunded = 'REFUNDED';
}
