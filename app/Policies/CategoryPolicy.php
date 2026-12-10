<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Category;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Category $category): bool
    {
        return $user->is_active
            && (
                $category->is_active
                || $user->hasAnyRole(['admin', 'manager'])
            );
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->hasAnyRole([
                'admin',
                'manager',
            ]);
    }

    public function update(User $user, Category $category): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Category $category): bool
    {
        return false;
    }

    public function toggleStatus(
        User $user,
        Category $category
    ): bool {

        return $this->create($user);
    }
}