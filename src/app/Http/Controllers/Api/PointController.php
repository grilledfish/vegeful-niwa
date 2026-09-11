<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PointTransaction;
use App\Services\PointService;
use Illuminate\Http\Request;

class PointController extends Controller
{
    public function __construct(private readonly PointService $service) {}

    public function balance(Request $request): array
    {
        return ['data' => ['balance' => $this->service->balance($request->user())]];
    }

    public function transactions(Request $request)
    {
        return ['data' => PointTransaction::query()->where('user_id', $request->user()->id)->latest()->paginate(50)];
    }
}
