<?php

namespace App\Enums;

enum AuditAction: string
{
    case Create = 'CREATE';
    case Update = 'UPDATE';
    case Confirm = 'CONFIRM';
    case Cancel = 'CANCEL';
    case Activate = 'ACTIVATE';
    case Deactivate = 'DEACTIVATE';
    case Adjust = 'ADJUST';
    case Delete = 'DELETE';
    case Login = 'LOGIN';
    case Logout = 'LOGOUT';
    case Reverse = 'REVERSE';
    case PointEarn = 'POINT_EARN';
    case PointSpend = 'POINT_SPEND';
    case PointReversal = 'POINT_REVERSAL';
    case RewardRedeem = 'REWARD_REDEEM';
    case RewardUse = 'REWARD_USE';
    case RewardCancel = 'REWARD_CANCEL';
    case MarketListingCreate = 'MARKET_LISTING_CREATE';
    case MarketListingPublish = 'MARKET_LISTING_PUBLISH';
    case RecipeAcquire = 'RECIPE_ACQUIRE';
    case MarketListingSubmit = 'MARKET_LISTING_SUBMIT';
    case MarketListingReview = 'MARKET_LISTING_REVIEW';
    case MarketListingUnpublish = 'MARKET_LISTING_UNPUBLISH';
    case MarketListingSuspend = 'MARKET_LISTING_SUSPEND';
    case MarketListingArchive = 'MARKET_LISTING_ARCHIVE';
    case MarketListingTokenRotate = 'MARKET_LISTING_TOKEN_ROTATE';
    case MarketConsent = 'MARKET_CONSENT';
    case MarketConsentWithdraw = 'MARKET_CONSENT_WITHDRAW';
    case MarketProfileUpdate = 'MARKET_PROFILE_UPDATE';
    case MarketReport = 'MARKET_REPORT';
    case MarketReportResolve = 'MARKET_REPORT_RESOLVE';
    case MarketListingReopen = 'MARKET_LISTING_REOPEN';
    case MarketAppeal = 'MARKET_APPEAL';
    case MarketAppealReview = 'MARKET_APPEAL_REVIEW';
    case MarketImageUpload = 'MARKET_IMAGE_UPLOAD';
    case MarketImageUpdate = 'MARKET_IMAGE_UPDATE';
    case MarketImageDelete = 'MARKET_IMAGE_DELETE';
    case MarketImageReject = 'MARKET_IMAGE_REJECT';
    case MarketSnapshot = 'MARKET_SNAPSHOT';
    case MarketFavorite = 'MARKET_FAVORITE';
    case MarketRating = 'MARKET_RATING';
    case MarketReactionModerate = 'MARKET_REACTION_MODERATE';
    case MarketComment = 'MARKET_COMMENT';
    case MarketCommentModerate = 'MARKET_COMMENT_MODERATE';
    case MarketCommentReport = 'MARKET_COMMENT_REPORT';
    case RecipeFork = 'RECIPE_FORK';
    case MarketManualVote = 'MARKET_MANUAL_VOTE';
    case MarketRepeatPurchaseVote = 'MARKET_REPEAT_PURCHASE_VOTE';
}
