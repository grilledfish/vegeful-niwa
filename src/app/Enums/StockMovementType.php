<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Purchase = 'PURCHASE';
    case Sale = 'SALE';
    case SaleCancel = 'SALE_CANCEL';
    case Waste = 'WASTE';
    case WasteCancel = 'WASTE_CANCEL';
    case Adjustment = 'ADJUSTMENT';
    case Stocktake = 'STOCKTAKE';
    case OtherIn = 'OTHER_IN';
    case OtherOut = 'OTHER_OUT';
}
