<?php

namespace App\Enums;

enum IdempotencyOperation: string
{
    case PurchaseConfirm = 'PURCHASE_CONFIRM';
    case PurchaseCancel = 'PURCHASE_CANCEL';
    case ReceiptConfirm = 'RECEIPT_CONFIRM';
    case ReceiptCancel = 'RECEIPT_CANCEL';
    case InventoryCountConfirm = 'INVENTORY_COUNT_CONFIRM';
    case InventoryCountCancel = 'INVENTORY_COUNT_CANCEL';
    case WasteConfirm = 'WASTE_CONFIRM';
    case WasteCancel = 'WASTE_CANCEL';
    case InventoryAdjust = 'INVENTORY_ADJUST';
    case SaleConfirm = 'SALE_CONFIRM';
    case ReceiptReverse = 'RECEIPT_REVERSE';
    case SaleReverse = 'SALE_REVERSE';
    case WasteReverse = 'WASTE_REVERSE';
    case InventoryCountReverse = 'INVENTORY_COUNT_REVERSE';
    case InventoryAdjustmentReverse = 'INVENTORY_ADJUSTMENT_REVERSE';
}
