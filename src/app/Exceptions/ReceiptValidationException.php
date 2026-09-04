<?php

namespace App\Exceptions;

use RuntimeException;

class ReceiptValidationException extends RuntimeException
{
    public function render(): mixed
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
