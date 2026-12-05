<?php

namespace App\Policies;

use App\Models\StripTemplate;
use App\Models\User;

class StripTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManageTemplates($user);
    }

    public function view(User $user, StripTemplate $template): bool
    {
        return $this->canManageTemplates($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageTemplates($user);
    }

    public function update(User $user, StripTemplate $template): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, StripTemplate $template): bool
    {
        return $this->create($user);
    }

    private function canManageTemplates(User $user): bool
    {
        return $user->is_active
            && in_array($user->role, [User::ROLE_ADMIN, User::ROLE_STAFF], true);
    }
}
