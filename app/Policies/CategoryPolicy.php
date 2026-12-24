<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class CategoryPolicy
{
    public function create(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function update(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function delete(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }
}
