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
    case PurchaseReversal = 'PURCHASE_REVERSAL';
    case SaleReversal = 'SALE_REVERSAL';
    case WasteReversal = 'WASTE_REVERSAL';
    case StocktakeReversal = 'STOCKTAKE_REVERSAL';
    case AdjustmentReversal = 'ADJUSTMENT_REVERSAL';
}
