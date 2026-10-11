<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\DemandFactorCalendarEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DemandFactorCalendarService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor): DemandFactorCalendarEntry
    {
        return DB::transaction(function () use ($data, $actor): DemandFactorCalendarEntry {
            $duplicate = DemandFactorCalendarEntry::query()->where([
                'store_id' => $data['store_id'], 'business_date' => $data['business_date'], 'record_type' => $data['record_type'],
            ])->lockForUpdate()->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['business_date' => '同一店舗・業務日・種別は登録済みです。']);
            }
            $entry = DemandFactorCalendarEntry::query()->create($this->attributes($data, $actor, true));
            $this->audit->record(AuditAction::Create, 'DEMAND_FACTOR_CALENDAR_ENTRY', $entry->id, [], $entry->getAttributes(), [], $actor);

            return $entry->fresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function update(DemandFactorCalendarEntry $entry, array $data, User $actor): DemandFactorCalendarEntry
    {
        return DB::transaction(function () use ($entry, $data, $actor): DemandFactorCalendarEntry {
            $entry = DemandFactorCalendarEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $before = $entry->getAttributes();
            $entry->update($this->attributes($data + $entry->only(['business_date']), $actor, false));
            $this->audit->record(AuditAction::Update, 'DEMAND_FACTOR_CALENDAR_ENTRY', $entry->id, $before, $entry->fresh()->getAttributes(), [], $actor);

            return $entry->fresh();
        });
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function importRow(array $data, User $actor): array
    {
        return DB::transaction(function () use ($data, $actor): array {
            $entry = DemandFactorCalendarEntry::query()->where([
                'store_id' => $data['store_id'], 'business_date' => $data['business_date'], 'record_type' => $data['record_type'],
            ])->lockForUpdate()->first();
            if ($entry) {
                $this->update($entry, $data, $actor);

                return ['status' => 'UPDATED', 'id' => $entry->id];
            }

            $entry = $this->create($data, $actor);

            return ['status' => 'CREATED', 'id' => $entry->id];
        });
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function attributes(array $data, User $actor, bool $creating): array
    {
        $date = CarbonImmutable::parse((string) $data['business_date'], 'Asia/Tokyo');
        $attributes = $data;
        $attributes['weekday'] = $date->dayOfWeek;
        $attributes['updated_by'] = $actor->id;
        if ($creating) {
            $attributes['created_by'] = $actor->id;
        }

        return $attributes;
    }
}
