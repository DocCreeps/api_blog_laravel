<?php

namespace App\Services;

use App\DTOs\CreateCommentData;
use App\Enums\CommentStatus;
use App\Enums\UserRole;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use App\Repositories\Contracts\CommentRepositoryInterface;

class CommentService
{
    public function __construct(
        protected CommentRepositoryInterface $commentRepository
    ) {}

    public function createComment(CreateCommentData $data, int $userId): Comment
    {
        $post = Post::findOrFail($data->post_id);
        $author = User::findOrFail($userId);
        Gate::forUser($author)->authorize('view', $post);

        if ($data->parent_id !== null) {
            $parent = Comment::find($data->parent_id);
            $usable = $parent
                && $parent->post_id === $post->id
                && ($parent->status === CommentStatus::APPROVED || $parent->user_id === $author->id);

            if (! $usable) {
                throw ValidationException::withMessages(['parent_id' => ['Commentaire parent invalide.']]);
            }
        }

        // Auto-approbation réservée à l'admin et à l'auteur de l'article
        $trusted = $author->role === UserRole::ADMIN || $post->user_id === $author->id;

        return $this->commentRepository->create([
            'content' => $data->content,
            'post_id' => $data->post_id,
            'parent_id' => $data->parent_id,
            'user_id' => $userId,
            'status' => ($trusted ? CommentStatus::APPROVED : CommentStatus::PENDING)->value,
        ]);
    }

    public function updateComment(Comment $comment, string $content, User $editor): Comment
    {
        $data = ['content' => $content];

        // Un commentaire modifié repasse en modération
        if ($editor->role !== UserRole::ADMIN && $comment->post?->user_id !== $editor->id) {
            $data['status'] = CommentStatus::PENDING->value;
        }

        return $this->commentRepository->update($comment, $data);
    }

    public function approveComment(Comment $comment): Comment
    {
        return $this->commentRepository->update($comment, [
            'status' => CommentStatus::APPROVED->value,
            'moderated_by' => auth()->id(),
            'moderated_at' => now(),
        ]);
    }

    public function rejectComment(Comment $comment): Comment
    {
        return $this->commentRepository->update($comment, [
            'status' => CommentStatus::REJECTED->value,
            'moderated_by' => auth()->id(),
            'moderated_at' => now(),
        ]);
    }

    public function deleteComment(Comment $comment): bool
    {
        return $this->commentRepository->delete($comment);
    }
}
