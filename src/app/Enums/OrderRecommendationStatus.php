<?php

namespace App\Enums;

enum OrderRecommendationStatus: string
{
    case Proposed = 'PROPOSED';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';
}
