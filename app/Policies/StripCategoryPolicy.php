<?php

namespace App\Policies;

use App\Models\StripCategory;
use App\Models\User;

class StripCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManageCategories($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageCategories($user);
    }

    public function update(User $user, StripCategory $category): bool
    {
        return $this->canManageCategories($user);
    }

    public function delete(User $user, StripCategory $category): bool
    {
        return $this->canManageCategories($user)
            && ! $category->templates()->withTrashed()->exists();
    }

    private function canManageCategories(User $user): bool
    {
        return $user->is_active
            && in_array($user->role, [User::ROLE_ADMIN, User::ROLE_STAFF], true);
    }
}
