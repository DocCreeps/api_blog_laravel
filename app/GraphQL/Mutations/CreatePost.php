<?php

namespace App\GraphQL\Mutations;

use App\DTOs\CreatePostData;
use App\GraphQL\Input;
use App\Http\Requests\StorePostRequest;
use App\Models\Post;
use App\Services\PostService;
use Illuminate\Support\Facades\Gate;

class CreatePost
{
    public function __invoke(mixed $root, array $args): Post
    {
        Gate::authorize('create', Post::class);
        $data = Input::validate($args, (new StorePostRequest)->rules());

        return app(PostService::class)->createPost(CreatePostData::fromArray($data, null), auth()->id());
    }
}
