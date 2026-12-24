<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CommentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ModerationController extends Controller
{
    public function reportPost(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('view', $post);

        return $this->report($request, $post);
    }

    public function reportComment(Request $request, Comment $comment): JsonResponse
    {
        abort_unless($comment->status === CommentStatus::APPROVED && $comment->post, 404);
        Gate::authorize('view', $comment->post);

        return $this->report($request, $comment);
    }

    public function index(Request $request): JsonResponse
    {
        $this->adminOnly($request);

        return response()->json(Report::whereNull('resolved_at')->oldest()->paginate(20));
    }

    public function resolve(Request $request, Report $report): JsonResponse
    {
        $this->adminOnly($request);
        $report->update(['resolved_at' => now()]);

        return response()->json(['message' => 'Signalement traité.']);
    }

    public function ban(Request $request, User $user): JsonResponse
    {
        $this->adminOnly($request);
        app(ModerationService::class)->ban($user);

        return response()->json(['message' => 'Utilisateur suspendu.']);
    }

    public function unban(Request $request, User $user): JsonResponse
    {
        $this->adminOnly($request);
        app(ModerationService::class)->unban($user);

        return response()->json(['message' => 'Utilisateur réactivé.']);
    }

    private function report(Request $request, Post|Comment $target): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        app(ModerationService::class)->report($request->user(), $target, $data['reason']);

        return response()->json(['message' => 'Signalement enregistré.'], 201);
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->role === UserRole::ADMIN, 403);
    }
}
