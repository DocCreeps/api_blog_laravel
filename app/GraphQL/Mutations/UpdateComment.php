<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Input;
use App\Models\Comment;
use App\Services\CommentService;
use Illuminate\Support\Facades\Gate;

class UpdateComment
{
    public function __invoke(mixed $root, array $args): Comment
    {
        $comment = Input::find(Comment::class, $args['id']);
        Gate::authorize('update', $comment);
        $data = Input::validate($args, ['content' => ['required', 'string', 'max:1000']]);

        return app(CommentService::class)->updateComment($comment, $data['content'], auth()->user());
    }
}
