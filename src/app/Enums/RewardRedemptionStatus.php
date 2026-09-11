<?php

namespace App\Enums;

enum RewardRedemptionStatus: string
{
    case Issued = 'ISSUED';
    case Used = 'USED';
    case Cancelled = 'CANCELLED';
    case Expired = 'EXPIRED';
}
