<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    public function postJson($uri, array $data = [], array $headers = [], $options = 0): TestResponse
    {
        if ($this->isIdempotentEndpoint($uri) && ! array_key_exists('Idempotency-Key', $headers)) {
            $headers['Idempotency-Key'] = 'test-'.Str::uuid();
        }

        return parent::postJson($uri, $data, $headers, $options);
    }

    private function isIdempotentEndpoint(string $uri): bool
    {
        return preg_match('#^/api/(purchases|receipts|inventory-counts|wastes|sales|inventory-adjustments)/\d+/(confirm|cancel|order|reverse)(?:\?.*)?$#', $uri) === 1
            || preg_match('#^/api/inventory-adjustments(?:\?.*)?$#', $uri) === 1;
    }
}
