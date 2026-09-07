<?php

namespace App\Enums;

enum InspectionLossReason: string
{
    case Damage = 'DAMAGE';
    case Spoilage = 'SPOILAGE';
    case WeightDifference = 'WEIGHT_DIFFERENCE';
    case QuantityDifference = 'QUANTITY_DIFFERENCE';
    case Other = 'OTHER';
}
