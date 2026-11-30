<?php

namespace App\Services;

use App\Models\PayrollAudit;
use App\Models\PayrollEmployee;
use App\Models\User;

class PayrollAuditService
{
    public function record(
        User $actor,
        string $event,
        ?string $period = null,
        ?PayrollEmployee $employee = null,
        mixed $before = null,
        mixed $after = null,
        array $metadata = [],
        ?string $subjectType = null,
        ?int $subjectId = null,
    ): PayrollAudit {
        $request = request();

        return PayrollAudit::create([
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'event' => $event,
            'period' => $period,
            'payroll_employee_id' => $employee?->id,
            'employee_name' => $employee?->display_name,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'before_data' => $this->normalize($before),
            'after_data' => $this->normalize($after),
            'metadata' => $metadata ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => mb_substr((string) $request?->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);
    }

    private function normalize(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        if (method_exists($value, 'toArray')) {
            return $value->toArray();
        }

        return ['value' => $value];
    }
}
