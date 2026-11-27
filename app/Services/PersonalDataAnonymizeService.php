<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\GdprAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PersonalDataAnonymizeService
{
    /**
     * Anonymize PII while preserving row IDs for related history.
     */
    public function anonymize(string $subjectType, int $subjectId, User $admin): Model
    {
        return DB::transaction(function () use ($subjectType, $subjectId, $admin): Model {
            $subject = $this->resolve($subjectType, $subjectId);

            match ($subjectType) {
                'customer' => $this->anonymizeCustomer($subject),
                'user' => $this->anonymizeUser($subject, $admin),
                default => throw new InvalidArgumentException("Unsupported subject type [{$subjectType}]."),
            };

            GdprAudit::query()->create([
                'admin_id' => $admin->id,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'action' => 'anonymize',
                'meta' => ['method' => 'redact_pii'],
            ]);

            return $subject->fresh();
        });
    }

    private function anonymizeCustomer(Customer $customer): void
    {
        $token = 'anon-'.$customer->id;

        $customer->forceFill([
            'name' => 'Anonymized Customer '.$token,
            'phone' => $token,
            'phone_normalized' => $token,
            'email' => $token.'@anonymized.invalid',
            'notes' => null,
        ])->save();
    }

    private function anonymizeUser(User $user, User $admin): void
    {
        if ($user->id === $admin->id) {
            throw new InvalidArgumentException('Administrators cannot anonymize their own account.');
        }

        $token = 'anon-'.$user->id;

        $user->forceFill([
            'name' => 'Anonymized User '.$token,
            'email' => $token.'@anonymized.invalid',
            'is_active' => false,
            'mfa_enabled' => false,
            'remember_token' => null,
        ])->save();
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
