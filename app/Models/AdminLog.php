<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminLog extends Model
{
    protected $fillable = ['admin_id', 'action', 'target_type', 'target_id'];

    public static function record(string $action, Model $target): void
    {
        $actor = auth('sanctum')->user();

        if ($actor?->role === \App\Enums\UserRole::ADMIN) {
            static::create([
                'admin_id' => $actor->id,
                'action' => $action,
                'target_type' => class_basename($target),
                'target_id' => $target->getKey(),
            ]);
        }
    }
}
