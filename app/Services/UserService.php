<?php

namespace App\Services;

use App\Models\User;
use App\Models\Role;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserService
{
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data) {

            $user = new User();

            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'phone' => $data['phone'] ?? null,
            ]);

            $user->role_id = $data['role_id'];
            $user->department_id = $data['department_id'] ?? null;
            $user->is_active = $data['is_active'] ?? true;

            $user->save();

            $this->audit(
                'user.created',
                $user,
                null,
                $this->snapshot($user)
            );

            return $user->load(['role', 'department']);
        });
    }

    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            $old = $this->snapshot($user);

            $user->fill(
                collect($data)
                    ->only(['name', 'email', 'phone'])
                    ->all()
            );

            if (array_key_exists('department_id', $data)) {
                $user->department_id = $data['department_id'];
            }

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
                $user->tokens()->delete();
            }

            $user->save();

            $this->audit(
                'user.updated',
                $user,
                $old,
                $this->snapshot($user)
            );

            return $user->load(['role', 'department']);
        });
    }

    public function changeRole(User $user, int $roleId): User
    {
        return DB::transaction(function () use ($user, $roleId) {

            $this->lockAdminRole();

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            $newRole = Role::findOrFail($roleId);

            if ($user->role_id === $newRole->id) {
                return $user->load(['role', 'department']);
            }

            if ($newRole->slug !== 'admin') {
                $this->ensureNotLastAdmin($user);
            }

            if ($user->isTechnician()
                && $newRole->slug !== 'technician') {

                $this->ensureNoActiveAssignments($user);

                $user->specialties()->detach();
            }

            $old = $this->snapshot($user);

            $user->role_id = $newRole->id;
            $user->save();

            // Révoquer les anciennes sessions API.
            $user->tokens()->delete();

            $this->audit(
                'user.role_changed',
                $user,
                $old,
                $this->snapshot($user)
            );

            return $user->load(['role', 'department']);
        });
    }

    public function setStatus(User $user, bool $active): User
    {
        return DB::transaction(function () use ($user, $active) {

            $this->lockAdminRole();

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (!$active) {
                $this->ensureNotLastAdmin($user);
                $this->ensureNoActiveAssignments($user);
            }

            $old = $this->snapshot($user);

            $user->is_active = $active;
            $user->save();

            if (!$active) {
                $user->tokens()->delete();
            }

            $this->audit(
                $active ? 'user.activated' : 'user.deactivated',
                $user,
                $old,
                $this->snapshot($user)
            );

            return $user->load(['role', 'department']);
        });
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {

            $this->lockAdminRole();

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            $this->ensureNotLastAdmin($user);
            $this->ensureNoActiveAssignments($user);

            $old = $this->snapshot($user);

            $user->is_active = false;
            $user->save();

            $user->tokens()->delete();

            $user->delete();

            $this->audit(
                'user.archived',
                $user,
                $old,
                $this->snapshot($user)
            );
        });
    }

    public function restore(User $user): User
    {
        return DB::transaction(function () use ($user) {

            $user = User::withTrashed()
                ->lockForUpdate()
                ->findOrFail($user->id);

            $old = $this->snapshot($user);

            $user->restore();

            // Le compte reste désactivé après restauration.
            $user->is_active = false;
            $user->save();

            $this->audit(
                'user.restored',
                $user,
                $old,
                $this->snapshot($user)
            );

            return $user->load(['role', 'department']);
        });
    }

    public function updateSpecialties(
        User $user,
        array $categoryIds
    ): User {

        return DB::transaction(function () use ($user, $categoryIds) {

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (!$user->isTechnician()) {
                throw ValidationException::withMessages([
                    'user' => 'Cet utilisateur n’est pas un technicien.',
                ]);
            }

            $old = $user->specialties()
                ->pluck('categories.id')
                ->all();

            $user->specialties()->sync($categoryIds);

            $this->audit(
                'user.specialties_updated',
                $user,
                ['category_ids' => $old],
                ['category_ids' => $categoryIds]
            );

            return $user->load([
                'role',
                'department',
                'specialties',
            ]);
        });
    }

    public function resetPassword(
        User $user,
        string $password
    ): void {

        DB::transaction(function () use ($user, $password) {

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            $user->password = Hash::make($password);
            $user->save();

            $user->tokens()->delete();

            $this->audit('user.password_reset', $user);
        });
    }

    private function lockAdminRole(): void
    {
        Role::where('slug', 'admin')
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function ensureNotLastAdmin(User $user): void
    {
        if (!$user->isAdmin() || !$user->is_active) {
            return;
        }

        $otherAdmins = User::active()
            ->where('id', '!=', $user->id)
            ->whereHas('role', function ($query) {
                $query->where('slug', 'admin');
            })
            ->exists();

        if (!$otherAdmins) {
            throw ValidationException::withMessages([
                'user' => 'Impossible de retirer le dernier administrateur actif.',
            ]);
        }
    }

    private function ensureNoActiveAssignments(User $user): void
    {
        if ($user->activeAssignments()->exists()) {
            throw ValidationException::withMessages([
                'user' => 'Réaffectez les tickets actifs avant cette opération.',
            ]);
        }
    }

    private function snapshot(User $user): array
    {
        return $user->only([
            'id',
            'name',
            'email',
            'phone',
            'role_id',
            'department_id',
            'is_active',
            'deleted_at',
        ]);
    }

    private function audit(
        string $action,
        User $user,
        ?array $old = null,
        ?array $new = null
    ): void {

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'entity_type' => User::class,
            'entity_id' => $user->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => request()->ip(),
        ]);
    }
}