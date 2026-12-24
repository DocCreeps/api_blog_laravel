<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Input;
use App\Models\Comment;
use App\Services\CommentService;
use Illuminate\Support\Facades\Gate;

class DeleteComment
{
    public function __invoke(mixed $root, array $args): bool
    {
        $comment = Input::find(Comment::class, $args['id']);
        Gate::authorize('delete', $comment);

        return app(CommentService::class)->deleteComment($comment);
    }
}
