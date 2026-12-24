<?php

namespace App\GraphQL\Mutations;

use App\DTOs\UpdatePostData;
use App\GraphQL\Input;
use App\Http\Requests\UpdatePostRequest;
use App\Models\Post;
use App\Services\PostService;
use Illuminate\Support\Facades\Gate;

class UpdatePost
{
    public function __invoke(mixed $root, array $args): Post
    {
        $post = Input::find(Post::class, $args['id']);
        Gate::authorize('update', $post);
        $data = Input::validate($args, (new UpdatePostRequest)->rules());

        return app(PostService::class)->updatePost($post, UpdatePostData::fromArray($data, null));
    }
}
