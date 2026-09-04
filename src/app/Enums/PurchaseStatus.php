<?php

namespace App\Enums;

enum PurchaseStatus: string
{
    case Draft = 'DRAFT';
    case Ordered = 'ORDERED';
    case Partial = 'PARTIAL';
    case Received = 'RECEIVED';
    case Cancelled = 'CANCELLED';
}
