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
}
