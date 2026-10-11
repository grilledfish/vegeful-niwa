<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DemandFactorCalendarEntryResource;
use App\Models\DemandFactorCalendarEntry;
use App\Services\DemandFactorCalendarService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class DemandFactorCalendarController extends Controller
{
    public function __construct(private readonly DemandFactorCalendarService $service) {}

    public function index(Request $request)
    {
        $this->authorizeUser($request);
        $data = $request->validate([
            'store_id' => ['sometimes', 'integer', 'exists:stores,id'],
            'record_type' => ['sometimes', Rule::in(['FORECAST', 'ACTUAL'])],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $query = DemandFactorCalendarEntry::query();
        $query->when(isset($data['store_id']), fn ($q) => $q->where('store_id', $data['store_id']));
        $query->when(isset($data['record_type']), fn ($q) => $q->where('record_type', $data['record_type']));
        $query->when(isset($data['from']), fn ($q) => $q->whereDate('business_date', '>=', $data['from']));
        $query->when(isset($data['to']), fn ($q) => $q->whereDate('business_date', '<=', $data['to']));

        return DemandFactorCalendarEntryResource::collection($query->orderBy('business_date')->orderBy('record_type')->paginate(100));
    }

    public function store(Request $request)
    {
        $this->authorizeUser($request);
        $entry = $this->service->create($this->validated($request->all()), $request->user());

        return (new DemandFactorCalendarEntryResource($entry))->response()->setStatusCode(201);
    }

    public function update(Request $request, DemandFactorCalendarEntry $demandFactor): DemandFactorCalendarEntryResource
    {
        $this->authorizeUser($request);
        $entry = $this->service->update($demandFactor, $this->validated($request->all(), true), $request->user());

        return new DemandFactorCalendarEntryResource($entry);
    }

    public function import(Request $request)
    {
        $this->authorizeUser($request);
        $request->validate(['csv' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $handle = fopen($request->file('csv')->getRealPath(), 'r');
        $headers = $handle === false ? false : fgetcsv($handle);
        if ($headers === false) {
            return response()->json(['message' => 'CSVを読み取れません。'], 422);
        }
        $results = [];
        $line = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            $row = count($headers) === count($values) ? array_combine($headers, $values) : false;
            if ($row === false) {
                $results[] = ['line' => $line, 'status' => 'FAILED', 'errors' => ['列数が一致しません。']];

                continue;
            }
            $row['promotion_flag'] = filter_var($row['promotion_flag'] ?? false, FILTER_VALIDATE_BOOL);
            $validator = Validator::make($row, $this->rules());
            if ($validator->fails()) {
                $results[] = ['line' => $line, 'status' => 'FAILED', 'errors' => $validator->errors()->all()];

                continue;
            }
            try {
                $results[] = ['line' => $line] + $this->service->importRow($validator->validated(), $request->user());
            } catch (\Throwable $exception) {
                report($exception);
                $results[] = ['line' => $line, 'status' => 'FAILED', 'errors' => ['保存に失敗しました。']];
            }
        }
        fclose($handle);
        $failed = count(array_filter($results, fn (array $result): bool => $result['status'] === 'FAILED'));

        return response()->json(['data' => ['total' => count($results), 'succeeded' => count($results) - $failed, 'failed' => $failed, 'rows' => $results]], $failed > 0 ? 207 : 200);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function validated(array $input, bool $partial = false): array
    {
        return Validator::make($input, $this->rules($partial))->validate();
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'store_id' => [$required, 'integer', 'exists:stores,id'],
            'business_date' => [$required, 'date_format:Y-m-d'],
            'record_type' => [$required, Rule::in(['FORECAST', 'ACTUAL'])],
            'weather_code' => ['nullable', 'string', 'max:30'],
            'minimum_temperature_c' => ['nullable', 'numeric', 'between:-99.99,99.99'],
            'maximum_temperature_c' => ['nullable', 'numeric', 'between:-99.99,99.99', 'gte:minimum_temperature_c'],
            'season_code' => ['nullable', 'string', 'max:30'],
            'event_code' => ['nullable', 'string', 'max:50'],
            'event_note' => ['nullable', 'string', 'max:500'],
            'promotion_flag' => ['sometimes', 'boolean'],
            'source' => [$required, 'string', 'max:30'],
        ];
    }

    private function authorizeUser(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(['ADMIN', 'OWNER', 'BUYER']), 403);
    }
}
