<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Input;
use App\Models\Comment;
use App\Services\FollowService;

class ToggleCommentLike
{
    public function __invoke(mixed $root, array $args): array
    {
        return app(FollowService::class)->toggleLikeComment(auth()->user(), Input::find(Comment::class, $args['id']));
    }
}
