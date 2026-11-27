<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\GdprAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class PersonalDataExportService
{
    /**
     * Build a portable JSON payload for a data subject.
     *
     * @return array{subject_type: string, subject_id: int, exported_at: string, data: array<string, mixed>}
     */
    public function export(string $subjectType, int $subjectId, User $admin): array
    {
        $subject = $this->resolve($subjectType, $subjectId);

        $data = match ($subjectType) {
            'customer' => $this->customerPayload($subject),
            'user' => $this->userPayload($subject),
            default => throw new InvalidArgumentException("Unsupported subject type [{$subjectType}]."),
        };

        GdprAudit::query()->create([
            'admin_id' => $admin->id,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'action' => 'export',
            'meta' => ['fields' => array_keys($data)],
        ]);

        return [
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'exported_at' => now()->toIso8601String(),
            'data' => $data,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function customerPayload(Customer $customer): array
    {
        return $customer->only([
            'id',
            'tenant_id',
            'name',
            'phone',
            'phone_normalized',
            'email',
            'notes',
            'created_at',
            'updated_at',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return $user->only([
            'id',
            'name',
            'email',
            'role_id',
            'is_active',
            'mfa_enabled',
            'created_at',
            'updated_at',
        ]);
    }

    private function resolve(string $subjectType, int $subjectId): Model
    {
        return match ($subjectType) {
            'customer' => Customer::query()->findOrFail($subjectId),
            'user' => User::query()->findOrFail($subjectId),
            default => throw new InvalidArgumentException("Unsupported subject type [{$subjectType}]."),
        };
    }
}
