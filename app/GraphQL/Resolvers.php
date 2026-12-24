<?php

namespace App\GraphQL;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class Resolvers
{
    public function published(mixed $root, array $args): Builder
    {
        return Post::query()
            ->published()
            ->when($args['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($args['tag_id'] ?? null, fn ($q, $id) => $q->whereHas('tags', fn ($t) => $t->whereKey($id)))
            ->when($args['search'] ?? null, fn ($q, $s) => $q->where(
                fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('content', 'like', "%{$s}%")
            ))
            ->latest();
    }

    /** Un brouillon est renvoyé comme inexistant à qui ne peut pas le voir. */
    public function post(mixed $root, array $args): ?Post
    {
        $post = Post::where('slug', $args['slug'])->first();

        return $post && Gate::forUser(auth('sanctum')->user())->allows('view', $post) ? $post : null;
    }

    public function comments(Post $post, array $args): iterable
    {
        return $post->comments()->approved()->whereNull('parent_id')->latest()->limit($this->limit($args))->get();
    }

    public function replies(Comment $comment, array $args): iterable
    {
        return $comment->replies()->approved()->oldest()->limit($this->limit($args))->get();
    }

    /** Coût d'une liste imbriquée : coût des champs enfants x nombre demandé. */
    public function complexity(int $childrenComplexity, array $args): int
    {
        return 1 + $childrenComplexity * $this->limit($args);
    }

    private function limit(array $args): int
    {
        return max(1, min(50, (int) ($args['first'] ?? 10)));
    }
}
