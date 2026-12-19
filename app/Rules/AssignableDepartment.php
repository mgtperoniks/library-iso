<?php

namespace App\Rules;

use App\Models\Department;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class AssignableDepartment implements ValidationRule
{
    public function __construct(
        protected ?int $currentDepartmentId = null
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $departmentId = (int) $value;

        if ($this->currentDepartmentId !== null && $departmentId === $this->currentDepartmentId) {
            if (! Department::whereKey($departmentId)->exists()) {
                $fail('Departemen yang dipilih tidak ditemukan.');
            }

            return;
        }

        $isActive = Department::whereKey($departmentId)
            ->where('is_active', true)
            ->exists();

        if (! $isActive) {
            $fail('Departemen yang dipilih sedang nonaktif dan tidak dapat digunakan untuk penugasan baru.');
        }
    }
}
