<?php

namespace App\Exceptions;

use RuntimeException;

class InventoryOperationException extends RuntimeException
{
    public function render(): mixed
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
