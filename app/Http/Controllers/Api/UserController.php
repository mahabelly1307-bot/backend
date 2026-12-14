<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Requests\User\ChangeRoleRequest;
use App\Http\Requests\User\UpdateSpecialtiesRequest;
use App\Http\Requests\User\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\Role;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function __construct(
        private UserService $userService
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', User::class);

        $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'department_id' => [
                'nullable',
                'integer',
                'exists:departments,id',
            ],
            'is_active' => ['nullable', 'boolean'],
            'clients_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = User::with(['role', 'department.company', 'company']);
        if ($request->boolean('clients_only')) {
            $query->clients();
        }

        if ($request->filled('search')) {

            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role_id')) {
            $query->where('role_id', $request->role_id);
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }

        if ($request->filled('is_active')) {
            $query->where(
                'is_active',
                $request->boolean('is_active')
            );
        }

        return UserResource::collection(
            $query->latest()
                ->paginate($request->integer('per_page', 15))
                ->withQueryString()
        );
    }

    public function store(StoreUserRequest $request)
    {
        $user = $this->userService->create(
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur créé avec succès.',
            'user' => new UserResource($user),
        ], 201);
    }

    public function show(User $user)
    {
        Gate::authorize('view', $user);

        return new UserResource(
            $user->load([
                'role',
                'department.company',
                'company',
                'specialties',
            ])
        );
    }

    public function update(
        UpdateUserRequest $request,
        User $user
    ) {
        $user = $this->userService->update(
            $user,
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur modifié avec succès.',
            'user' => new UserResource($user),
        ]);
    }

    public function changeRole(
        ChangeRoleRequest $request,
        User $user
    ) {
        $user = $this->userService->changeRole(
            $user,
            (int) $request->validated('role_id'),
            $request->safe()->only(['company_id', 'department_id']),
        );

        return response()->json([
            'success' => true,
            'message' => 'Rôle modifié avec succès.',
            'user' => new UserResource($user),
        ]);
    }

    public function updateStatus(Request $request, User $user)
    {
        Gate::authorize('toggleStatus', $user);

        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $user = $this->userService->setStatus(
            $user,
            (bool) $data['is_active']
        );

        return response()->json([
            'success' => true,
            'message' => 'État du compte modifié.',
            'user' => new UserResource($user),
        ]);
    }

    public function updateSpecialties(
        UpdateSpecialtiesRequest $request,
        User $user
    ) {
        $user = $this->userService->updateSpecialties(
            $user,
            $request->validated('category_ids')
        );

        return response()->json([
            'success' => true,
            'message' => 'Spécialités modifiées avec succès.',
            'user' => new UserResource($user),
        ]);
    }

    public function resetPassword(
        ResetPasswordRequest $request,
        User $user
    ) {
        $this->userService->resetPassword(
            $user,
            $request->validated('password')
        );

        return response()->json([
            'success' => true,
            'message' => 'Mot de passe réinitialisé.',
        ]);
    }

    public function destroy(User $user)
    {
        Gate::authorize('delete', $user);

        $this->userService->delete($user);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur archivé avec succès.',
        ]);
    }

    public function archived(Request $request)
    {
        Gate::authorize('viewAny', User::class);

        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return UserResource::collection(
            User::onlyTrashed()
                ->with(['role', 'department.company', 'company'])
                ->latest('deleted_at')
                ->paginate($request->integer('per_page', 15))
        );
    }

    public function restore(int $id)
    {
        $user = User::onlyTrashed()->findOrFail($id);

        Gate::authorize('restore', $user);

        $user = $this->userService->restore($user);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur restauré avec succès.',
            'user' => new UserResource($user),
        ]);
    }

    public function roles()
    {
        Gate::authorize('viewAny', User::class);

        return response()->json([
            'data' => Role::orderBy('id')
                ->get(['id', 'name', 'slug', 'description']),
        ]);
    }

    public function statistics()
    {
        Gate::authorize('viewAny', User::class);

        return response()->json([
            'total_users' => User::count(),
            'active_users' => User::active()->count(),
            'inactive_users' => User::where('is_active', false)->count(),
            'total_technicians' => User::technicians()->count(),
            'total_clients' => User::clients()->count(),
            'archived_users' => User::onlyTrashed()->count(),

            'users_by_role' => Role::withCount('users')->get(),
        ]);
    }
}
