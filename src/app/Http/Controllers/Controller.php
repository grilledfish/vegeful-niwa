<?php

namespace App\Http\Controllers;

use App\Enums\IdempotencyOperation;
use App\Services\IdempotencyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class Controller
{
    protected function idempotent(Request $request, IdempotencyOperation $operation, ?string $resourceType, ?int $resourceId, Closure $callback): Response
    {
        return app(IdempotencyService::class)->execute($request, $operation, $resourceType, $resourceId, $callback);
    }
}
