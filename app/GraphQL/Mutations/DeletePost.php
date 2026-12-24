<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Input;
use App\Models\Post;
use App\Services\PostService;
use Illuminate\Support\Facades\Gate;

class DeletePost
{
    public function __invoke(mixed $root, array $args): bool
    {
        $post = Input::find(Post::class, $args['id']);
        Gate::authorize('delete', $post);

        return app(PostService::class)->deletePost($post);
    }
}
