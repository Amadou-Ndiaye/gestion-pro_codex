<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'role' => ['sometimes', 'nullable', Rule::in(['admin', 'employee'])],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'inactive'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $users = User::query()
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')->paginate(10)->withQueryString();

        return UserResource::collection($users);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'role' => ['required', Rule::in(['admin', 'employee'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $user = User::query()->create([
            'name' => $data['name'], 'email' => $data['email'],
            'password' => Hash::make($data['password']), 'role' => $data['role'],
            'is_active' => $data['status'] === 'active',
        ]);

        return UserResource::make($user)->response()->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        return UserResource::make($user);
    }

    public function update(Request $request, User $user): UserResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', 'nullable', 'string', 'min:12', 'confirmed'],
            'role' => ['sometimes', 'required', Rule::in(['admin', 'employee'])],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
        ]);

        $updated = DB::transaction(function () use ($user, $data): User {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $nextRole = $data['role'] ?? $locked->role;
            $nextStatus = $data['status'] ?? ($locked->is_active ? 'active' : 'inactive');

            if ($locked->role === 'admin' && $locked->is_active && ($nextRole !== 'admin' || $nextStatus !== 'active')) {
                $this->ensureAnotherActiveAdminExists();
            }

            $attributes = $data;
            unset($attributes['status']);
            if (array_key_exists('status', $data)) $attributes['is_active'] = $data['status'] === 'active';
            if (empty($attributes['password'])) unset($attributes['password']);
            else $attributes['password'] = Hash::make($attributes['password']);
            $locked->fill($attributes)->save();

            return $locked->refresh();
        });

        return UserResource::make($updated);
    }

    public function destroy(User $user): JsonResponse
    {
        DB::transaction(function () use ($user): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($locked->role === 'admin' && $locked->is_active) $this->ensureAnotherActiveAdminExists();
            $locked->delete();
        });

        return response()->json(status: 204);
    }

    private function ensureAnotherActiveAdminExists(): void
    {
        $admins = User::query()->where('role', 'admin')->where('is_active', true)->lockForUpdate()->get(['id']);
        if ($admins->count() <= 1) {
            throw ValidationException::withMessages([
                'user' => 'Le dernier administrateur actif ne peut pas être désactivé, rétrogradé ou supprimé.',
            ]);
        }
    }
}
