<?php

namespace App\GraphQL;

use App\Enums\CommentStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Services\CommentService;
use App\Services\FollowService;
use App\Services\ModerationService;
use GraphQL\Error\UserError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class Community
{
    // --- Lecture

    public function bookmarks()
    {
        return auth()->user()->bookmarks()->published();
    }

    public function notifications()
    {
        return auth()->user()->notifications();
    }

    public function revisions(mixed $root, array $args)
    {
        $post = Input::find(Post::class, $args['post_id']);
        Gate::authorize('update', $post);

        return $post->revisions()->latest('id');
    }

    public function reports()
    {
        $this->adminOnly();

        return Report::query()->whereNull('resolved_at')->oldest();
    }

    public function notificationData(mixed $notification, array $args, mixed $context, $info): mixed
    {
        return $notification->data[$info->fieldName] ?? null;
    }

    // --- Lecteur

    public function updateProfile(mixed $root, array $args): User
    {
        $data = Input::validate($args, [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        auth()->user()->update($data);

        return auth()->user();
    }

    public function toggleBookmark(mixed $root, array $args): bool
    {
        $post = Input::find(Post::class, $args['post_id']);
        Gate::authorize('view', $post);

        return count(auth()->user()->bookmarks()->toggle($post->id)['attached']) > 0;
    }

    public function readNotification(mixed $root, array $args): bool
    {
        $notification = auth()->user()->notifications()->find($args['id'])
            ?? throw new UserError('Ressource introuvable.');
        $notification->markAsRead();

        return true;
    }

    public function followUser(mixed $root, array $args): bool
    {
        $target = Input::find(User::class, $args['id']);

        if ($target->id === auth()->id()) {
            throw new UserError('Vous ne pouvez pas vous suivre vous-même.');
        }

        return count(auth()->user()->following()->toggle($target->id)['attached']) > 0;
    }

    public function followCategory(mixed $root, array $args): bool
    {
        $category = Input::find(Category::class, $args['id']);

        return (bool) app(FollowService::class)->toggleFollowCategory(auth()->user(), $category)['following'];
    }

    // --- Signalements et modération

    public function reportPost(mixed $root, array $args): bool
    {
        $post = Input::find(Post::class, $args['id']);
        Gate::authorize('view', $post);

        return $this->report($post, $args);
    }

    public function reportComment(mixed $root, array $args): bool
    {
        $comment = Input::find(Comment::class, $args['id']);

        if ($comment->status !== CommentStatus::APPROVED || ! $comment->post) {
            throw new UserError('Ressource introuvable.');
        }
        Gate::authorize('view', $comment->post);

        return $this->report($comment, $args);
    }

    public function resolveReport(mixed $root, array $args): bool
    {
        $this->adminOnly();

        return Input::find(Report::class, $args['id'])->update(['resolved_at' => now()]);
    }

    public function approveComment(mixed $root, array $args): Comment
    {
        $comment = Input::find(Comment::class, $args['id']);
        Gate::authorize('moderate', Comment::class);
        app(CommentService::class)->approveComment($comment);

        return $comment->refresh();
    }

    public function rejectComment(mixed $root, array $args): Comment
    {
        $comment = Input::find(Comment::class, $args['id']);
        Gate::authorize('moderate', Comment::class);
        app(CommentService::class)->rejectComment($comment);

        return $comment->refresh();
    }

    public function banUser(mixed $root, array $args): bool
    {
        $this->adminOnly();
        $user = Input::find(User::class, $args['id']);
        Input::guard(fn () => app(ModerationService::class)->ban($user));

        return true;
    }

    public function unbanUser(mixed $root, array $args): bool
    {
        $this->adminOnly();
        app(ModerationService::class)->unban(Input::find(User::class, $args['id']));

        return true;
    }

    private function report(Post|Comment $target, array $args): bool
    {
        $data = Input::validate($args, ['reason' => ['required', 'string', 'max:500']]);
        Input::guard(fn () => app(ModerationService::class)->report(auth()->user(), $target, $data['reason']));

        return true;
    }

    private function adminOnly(): void
    {
        if (auth()->user()->role !== UserRole::ADMIN) {
            throw new AuthorizationException('Action réservée aux administrateurs.');
        }
    }
}
