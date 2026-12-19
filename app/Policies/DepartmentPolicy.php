<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;

class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'mr', 'director', 'kabag', 'auditor', 'viewer']);
    }

    public function view(User $user, Department $department): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->isAuthorizedOperator($user);
    }

    public function update(User $user, Department $department): bool
    {
        return $this->isAuthorizedOperator($user);
    }

    public function toggleActive(User $user, Department $department): bool
    {
        return $this->isAuthorizedOperator($user);
    }

    protected function isAuthorizedOperator(User $user): bool
    {
        $email = strtolower(trim((string) $user->email));
        if ($email === '') {
            return false;
        }

        $allowed = array_map(
            static fn ($item) => strtolower(trim((string) $item)),
            (array) config('departments.operator_emails', [])
        );

        return in_array($email, array_filter($allowed), true);
    }
}
