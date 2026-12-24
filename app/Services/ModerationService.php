<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ModerationService
{
    public function report(User $user, Post|Comment $target, string $reason): Report
    {
        $key = ['user_id' => $user->id, 'reportable_type' => $target->getMorphClass(), 'reportable_id' => $target->id];

        if (Report::where($key)->exists()) {
            throw ValidationException::withMessages(['reason' => ['Vous avez déjà signalé ce contenu.']]);
        }

        return Report::forceCreate([...$key, 'reason' => $reason]);
    }

    public function ban(User $user): void
    {
        if ($user->role === UserRole::ADMIN) {
            throw ValidationException::withMessages(['user' => ['Impossible de suspendre un admin.']]);
        }

        $user->forceFill(['banned_at' => now()])->save();
        $user->tokens()->delete();
    }

    public function unban(User $user): void
    {
        $user->forceFill(['banned_at' => null])->save();
    }
}
