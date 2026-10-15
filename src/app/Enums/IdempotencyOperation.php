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
    case MarketListingCreate = 'MARKET_LISTING_CREATE';
    case MarketListingUpdate = 'MARKET_LISTING_UPDATE';
    case MarketListingSubmit = 'MARKET_LISTING_SUBMIT';
    case MarketListingReview = 'MARKET_LISTING_REVIEW';
    case MarketListingPublish = 'MARKET_LISTING_PUBLISH';
    case MarketListingUnpublish = 'MARKET_LISTING_UNPUBLISH';
    case MarketListingSuspend = 'MARKET_LISTING_SUSPEND';
    case MarketListingArchive = 'MARKET_LISTING_ARCHIVE';
    case MarketListingTokenRotate = 'MARKET_LISTING_TOKEN_ROTATE';
    case MarketConsent = 'MARKET_CONSENT';
    case MarketReport = 'MARKET_REPORT';
    case MarketReportResolve = 'MARKET_REPORT_RESOLVE';
    case MarketListingAppeal = 'MARKET_LISTING_APPEAL';
    case MarketAppealReview = 'MARKET_APPEAL_REVIEW';
    case MarketListingReopen = 'MARKET_LISTING_REOPEN';
    case MarketImageUpload = 'MARKET_IMAGE_UPLOAD';
    case MarketImageUpdate = 'MARKET_IMAGE_UPDATE';
    case MarketImageDelete = 'MARKET_IMAGE_DELETE';
    case MarketProfileImageUpload = 'MARKET_PROFILE_IMAGE_UPLOAD';
    case OrderRecommendationApprove = 'ORDER_RECOMMENDATION_APPROVE';
    case OrderRecommendationReject = 'ORDER_RECOMMENDATION_REJECT';
    case PurchaseFaxMarkSent = 'PURCHASE_FAX_MARK_SENT';
    case DirectPurchaseRecord = 'DIRECT_PURCHASE_RECORD';
    case CustomerOrderCreate = 'CUSTOMER_ORDER_CREATE';
    case CustomerOrderAccept = 'CUSTOMER_ORDER_ACCEPT';
    case CustomerOrderStatusUpdate = 'CUSTOMER_ORDER_STATUS_UPDATE';
    case CustomerOrderCancel = 'CUSTOMER_ORDER_CANCEL';
    case MarketFavoriteUpdate = 'MARKET_FAVORITE_UPDATE';
    case MarketRatingUpdate = 'MARKET_RATING_UPDATE';
    case MarketRatingCancel = 'MARKET_RATING_CANCEL';
    case MarketReactionModerate = 'MARKET_REACTION_MODERATE';
    case MarketRecipeFork = 'MARKET_RECIPE_FORK';
    case MarketManualVote = 'MARKET_MANUAL_VOTE';
}
