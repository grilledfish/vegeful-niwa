<?php

namespace App\Http\Requests\Concerns;

trait MasterRequestRules
{
    protected function updateRules(array $rules): array
    {
        return array_map(fn (array|string $rule): array => ['sometimes', ...((array) $rule)], $rules);
    }
}
