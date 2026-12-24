<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Corbeille : l'admin voit tout, un auteur uniquement ses articles. */
class TrashController extends Controller
{
    private const MODELS = ['posts' => Post::class, 'comments' => Comment::class, 'categories' => Category::class, 'tags' => Tag::class];

    public function index(Request $request, string $type): JsonResponse
    {
        $query = self::MODELS[$type]::onlyTrashed();

        if ($request->user()->role !== UserRole::ADMIN) {
            abort_unless($type === 'posts', 403);
            $query->where('user_id', $request->user()->id);
        }

        return response()->json($query->latest('deleted_at')->paginate(20));
    }

    public function restore(Request $request, string $type, string $id): JsonResponse
    {
        $item = self::MODELS[$type]::onlyTrashed()->findOrFail($id);
        $user = $request->user();

        abort_unless($user->role === UserRole::ADMIN || ($type === 'posts' && $item->user_id === $user->id), 403);

        $item->restore();
        AdminLog::record('restore', $item);

        return response()->json(['message' => 'Élément restauré.']);
    }
}
