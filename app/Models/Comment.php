<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'post_id', 'parent_id', 'content', 'status', 'moderated_by', 'moderated_at'])]
class Comment extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => \App\Enums\CommentStatus::class,
        ];
    }

    public function statusValue(): string
    {
        return $this->status->value;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function likes(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'like_comment')->withTimestamps();
    }

    public function scopeApproved(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('status', \App\Enums\CommentStatus::APPROVED);
    }

    protected static function booted(): void
    {
        static::saved(function (Comment $comment) {
            if ($comment->status !== \App\Enums\CommentStatus::APPROVED || $comment->notified_at) {
                return;
            }

            $recipient = $comment->parent?->user;

            if ($recipient && $recipient->id !== $comment->user_id) {
                $recipient->notify(new \App\Notifications\BlogNotification('reply', [
                    'comment_id' => $comment->id, 'post_id' => $comment->post_id,
                ]));
                $comment->forceFill(['notified_at' => now()])->saveQuietly();
            }
        });
    }
}
