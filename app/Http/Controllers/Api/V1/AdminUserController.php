<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === UserRole::ADMIN, 403);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', Rule::enum(UserRole::class)],
        ]);

        $users = User::query()
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(
                fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->orderBy('id')
            ->paginate(20)
            ->through(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role->value,
                'verified' => $u->hasVerifiedEmail(), 'banned' => $u->banned_at !== null,
                'two_factor' => $u->hasTwoFactor(), 'created_at' => $u->created_at,
            ]);

        return response()->json($users);
    }

    public function updateRole(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->role === UserRole::ADMIN, 403);
        abort_if($user->is($request->user()), 422, 'Vous ne pouvez pas changer votre propre rôle.');
        $data = $request->validate(['role' => ['required', Rule::enum(UserRole::class)]]);

        $user->forceFill(['role' => $data['role']])->save();
        AdminLog::record('role_'.$data['role'], $user);

        return response()->json(['message' => 'Rôle modifié.']);
    }
}
