<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'slug', 'content', 'image_path', 'status', 'user_id', 'category_id', 'excerpt', 'published_at'])]
class Post extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => \App\Enums\PostStatus::class,
            'published_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function likes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'like_post', 'post_id', 'user_id')->withTimestamps();
    }

    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            if ($post->status === \App\Enums\PostStatus::PUBLISHED) {
                $post->published_at ??= now();
            }
        });

        static::updating(function (Post $post) {
            if ($post->isDirty(['title', 'content'])) {
                $post->revisions()->create([
                    'user_id' => auth()->id(),
                    'title' => $post->getOriginal('title'),
                    'content' => $post->getOriginal('content'),
                ]);
            }
        });

        static::saved(fn (Post $post) => $post->notifyFollowers());
    }

    public function notifyFollowers(): void
    {
        if (! $this->isPublic() || $this->notified_at) {
            return;
        }

        \Illuminate\Support\Facades\Notification::send(
            $this->author->followers,
            new \App\Notifications\BlogNotification('new_post', ['post_id' => $this->id, 'title' => $this->title])
        );

        $this->forceFill(['notified_at' => now()])->saveQuietly();
    }

    public function isPublic(): bool
    {
        return $this->status === \App\Enums\PostStatus::PUBLISHED
            && $this->published_at !== null
            && $this->published_at->lte(now());
    }

    public function scopePublished(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('status', \App\Enums\PostStatus::PUBLISHED)->where('published_at', '<=', now());
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PostRevision::class);
    }
}
