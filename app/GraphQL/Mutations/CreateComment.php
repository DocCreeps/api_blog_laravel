<?php

namespace App\GraphQL\Mutations;

use App\DTOs\CreateCommentData;
use App\GraphQL\Input;
use App\Http\Requests\StoreCommentRequest;
use App\Models\Comment;
use App\Services\CommentService;
use Illuminate\Support\Facades\Gate;

class CreateComment
{
    public function __invoke(mixed $root, array $args): Comment
    {
        Gate::authorize('create', Comment::class);
        $data = Input::validate($args, (new StoreCommentRequest)->rules());

        return Input::guard(fn () => app(CommentService::class)->createComment(CreateCommentData::fromArray($data), auth()->id()));
    }
}
