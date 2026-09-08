<?php

namespace App\Services;

use App\Enums\IdempotencyOperation;
use App\Enums\IdempotencyStatus;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class IdempotencyService
{
    public function execute(Request $request, IdempotencyOperation $operation, ?string $resourceType, ?int $resourceId, Closure $callback): Response|SymfonyResponse
    {
        $key = $this->validatedKey($request);
        $hash = $this->requestHash($request, $operation);
        [$record, $reserved] = $this->reserve($key, $operation, $hash, $resourceType, $resourceId);

        if ($record->status === IdempotencyStatus::Completed) {
            return response()->json($record->response_body, $record->response_status)->header('Idempotency-Replayed', 'true');
        }
        if (! $reserved && $record->status === IdempotencyStatus::Processing) {
            abort(409, '同じ操作が処理中です。処理結果を確認してから再送してください。');
        }

        try {
            return DB::transaction(function () use ($record, $callback, $resourceType, $resourceId, $request): Response|SymfonyResponse {
                $response = $callback();
                $response = $this->toResponse($response, $request);
                $record->update([
                    'status' => IdempotencyStatus::Completed,
                    'response_status' => $response->getStatusCode(),
                    'response_body' => json_decode($response->getContent() ?: 'null', true),
                    'resource_type' => $resourceType,
                    'resource_id' => $resourceId,
                    'completed_at' => now(),
                ]);

                return $response;
            });
        } catch (Throwable $exception) {
            $record->fresh()?->update(['status' => IdempotencyStatus::Failed]);
            throw $exception;
        }
    }

    private function reserve(string $key, IdempotencyOperation $operation, string $hash, ?string $resourceType, ?int $resourceId): array
    {
        $attributes = ['user_id' => Auth::id(), 'idempotency_key' => $key, 'operation' => $operation];
        $existing = IdempotencyKey::query()->where($attributes)->first();
        if ($existing) {
            $wasFailed = $existing->status === IdempotencyStatus::Failed;

            return [$this->resolveExisting($existing, $hash, $resourceType, $resourceId), $wasFailed];
        }

        try {
            return [IdempotencyKey::query()->create($attributes + [
                'request_hash' => $hash,
                'status' => IdempotencyStatus::Processing,
                'resource_type' => $resourceType,
                'resource_id' => $resourceId,
                'created_at' => now(),
                'expires_at' => now()->addHours((int) config('idempotency.ttl_hours', 24)),
            ]), true];
        } catch (QueryException $exception) {
            $existing = IdempotencyKey::query()->where($attributes)->first();
            if (! $existing) {
                throw $exception;
            }

            $wasFailed = $existing->status === IdempotencyStatus::Failed;

            return [$this->resolveExisting($existing, $hash, $resourceType, $resourceId), $wasFailed];
        }
    }

    private function resolveExisting(IdempotencyKey $record, string $hash, ?string $resourceType, ?int $resourceId): IdempotencyKey
    {
        if ($record->request_hash !== $hash) {
            abort(409, 'このIdempotency-Keyは別のリクエストで使用済みです。');
        }
        if ($record->status === IdempotencyStatus::Completed) {
            return $record;
        }
        if ($record->status === IdempotencyStatus::Processing) {
            abort(409, '同じ操作が処理中です。処理結果を確認してから再送してください。');
        }

        $record->update([
            'status' => IdempotencyStatus::Processing,
            'response_status' => null,
            'response_body' => null,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'completed_at' => null,
            'expires_at' => now()->addHours((int) config('idempotency.ttl_hours', 24)),
        ]);

        return $record;
    }

    private function validatedKey(Request $request): string
    {
        $key = (string) $request->header('Idempotency-Key', '');
        if ($key === '' || Str::length($key) > 128 || preg_match('/[\x00-\x1F\x7F]/', $key)) {
            abort(422, 'Idempotency-Keyは1〜128文字で指定してください。');
        }

        return $key;
    }

    private function requestHash(Request $request, IdempotencyOperation $operation): string
    {
        $body = $request->all();
        $this->sortKeys($body);
        $payload = ['method' => $request->method(), 'route' => $request->path(), 'operation' => $operation->value, 'body' => $body];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    private function sortKeys(mixed &$value): void
    {
        if (! is_array($value)) {
            return;
        }
        foreach ($value as &$child) {
            $this->sortKeys($child);
        }
        if (! array_is_list($value)) {
            ksort($value);
        }
    }

    private function toResponse(mixed $response, Request $request): Response|SymfonyResponse
    {
        if ($response instanceof Responsable) {
            return $response->toResponse($request);
        }
        if ($response instanceof Response || $response instanceof SymfonyResponse) {
            return $response;
        }

        return response()->json($response);
    }
}
