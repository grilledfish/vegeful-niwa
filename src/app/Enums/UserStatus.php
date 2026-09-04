<?php

namespace App\Enums;

enum UserStatus: string
{
    case Active = 'ACTIVE';
    case Locked = 'LOCKED';
    case Inactive = 'INACTIVE';
}
