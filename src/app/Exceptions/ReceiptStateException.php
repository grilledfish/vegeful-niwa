<?php

namespace App\Exceptions;

use RuntimeException;

class ReceiptStateException extends RuntimeException
{
    public function render(): mixed
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
