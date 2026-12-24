<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Models\Post;
use App\Support\Image;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Profil, favoris et notifications de l'utilisateur connecté. */
class ReaderController extends Controller
{
    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'avatar' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,webp', 'max:1024'],
        ]);

        if ($request->hasFile('avatar')) {
            $data['avatar_path'] = Image::store($request->file('avatar'), 'avatars', 512);
        }
        unset($data['avatar']);

        $request->user()->update($data);

        return response()->json(['user' => new UserResource($request->user())]);
    }

    public function toggleBookmark(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('view', $post);
        $result = $request->user()->bookmarks()->toggle($post->id);

        return response()->json(['bookmarked' => count($result['attached']) > 0]);
    }

    public function bookmarks(Request $request): JsonResponse
    {
        $posts = $request->user()->bookmarks()->published()->with(['author', 'category', 'tags'])->paginate(10);

        return PostResource::collection($posts)->response();
    }

    public function notifications(Request $request): JsonResponse
    {
        return response()->json($request->user()->notifications()->paginate(20));
    }

    public function readNotification(Request $request, string $id): JsonResponse
    {
        // Recherche limitée aux notifications de l'utilisateur : 404 sinon
        $request->user()->notifications()->findOrFail($id)->markAsRead();

        return response()->json(['message' => 'Notification lue.']);
    }

    public function revisions(Post $post): JsonResponse
    {
        Gate::authorize('update', $post);

        return response()->json($post->revisions()->latest('id')->paginate(10));
    }
}
