<?php

namespace App\Enums;

enum PointTransactionType: string
{
    case Earn = 'EARN';
    case Spend = 'SPEND';
    case Reversal = 'REVERSAL';
    case Adjustment = 'ADJUSTMENT';
    case Bonus = 'BONUS';
    case Expiration = 'EXPIRATION';
}
