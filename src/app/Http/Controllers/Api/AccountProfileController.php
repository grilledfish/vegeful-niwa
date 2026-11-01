<?php

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\UserAccountProfile;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AccountProfileController extends Controller
{
    public function show(Request $request): array
    {
        return ['data' => $this->data($request->user())];
    }

    public function update(Request $request, AuditLogService $audit): array
    {
        $user = $request->user();
        $input = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'full_name' => ['required', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:1900-01-01'],
            'gender' => ['nullable', Rule::in(['FEMALE', 'MALE', 'NON_BINARY', 'OTHER', 'PREFER_NOT_TO_SAY'])],
            'postal_code' => ['nullable', 'regex:/^\d{3}-?\d{4}$/'],
            'prefecture' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:100'],
            'address_line' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($user, $input, $audit): void {
            $user->update(['email' => trim($input['email'])]);
            $profile = UserAccountProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'full_name' => trim($input['full_name']),
                    'birth_date' => $input['birth_date'] ?? null,
                    'gender' => $input['gender'] ?? null,
                    'postal_code' => isset($input['postal_code']) ? trim($input['postal_code']) : null,
                    'prefecture' => isset($input['prefecture']) ? trim($input['prefecture']) : null,
                    'city' => isset($input['city']) ? trim($input['city']) : null,
                    'address_line' => isset($input['address_line']) ? trim($input['address_line']) : null,
                ],
            );
            $audit->record(AuditAction::Update, 'USER_ACCOUNT_PROFILE', $profile->id, [], ['updated_fields' => array_keys($input)], [], $user);
        });

        return ['data' => $this->data($user->fresh())];
    }

    private function data($user): array
    {
        $profile = $user->accountProfile;

        return [
            'email' => $user->email,
            'full_name' => $profile?->full_name,
            'birth_date' => $profile?->birth_date?->format('Y-m-d'),
            'age' => $profile?->birth_date?->age,
            'gender' => $profile?->gender,
            'postal_code' => $profile?->postal_code,
            'prefecture' => $profile?->prefecture,
            'city' => $profile?->city,
            'address_line' => $profile?->address_line,
        ];
    }
}
