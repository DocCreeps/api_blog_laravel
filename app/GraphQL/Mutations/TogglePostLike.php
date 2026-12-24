<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Input;
use App\Models\Post;
use App\Services\FollowService;

class TogglePostLike
{
    public function __invoke(mixed $root, array $args): array
    {
        return app(FollowService::class)->toggleLikePost(auth()->user(), Input::find(Post::class, $args['id']));
    }
}
