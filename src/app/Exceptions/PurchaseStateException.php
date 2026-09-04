<?php

namespace App\Exceptions;

use RuntimeException;

class PurchaseStateException extends RuntimeException
{
    public function render(): mixed
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
