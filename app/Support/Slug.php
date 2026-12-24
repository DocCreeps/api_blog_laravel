<?php

namespace App\Support;

use Illuminate\Support\Str;

class Slug
{
    /** Slug unique, lignes supprimées logiquement comprises. */
    public static function unique(string $model, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'element';
        $slug = $base;

        for ($i = 1; $model::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
