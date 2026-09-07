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
}
