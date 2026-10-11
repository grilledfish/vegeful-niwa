<?php

namespace App\Enums;

enum PurchaseSourceType: string
{
    case FaxOrder = 'FAX_ORDER';
    case DirectPurchase = 'DIRECT_PURCHASE';
}
