<?php

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('moderation d un commentaire', function () {
    $post = article();
    $reader = user();
    $id = $this->actingAs($reader)->postJson('/api/v1/comments', ['post_id' => $post->id, 'content' => 'Salut'])
        ->assertCreated()->assertJsonPath('comment.status', 'pending')->json('comment.id');
    $this->getJson("/api/v1/posts/{$post->id}/comments")->assertJsonCount(0, 'data');
    $this->postJson("/api/v1/comments/{$id}/approve")->assertForbidden();

    $admin = user('admin');
    $this->actingAs($admin)->postJson("/api/v1/comments/{$id}/approve")->assertOk();
    $this->getJson("/api/v1/posts/{$post->id}/comments")->assertJsonCount(1, 'data');
    expect(Comment::find($id)->moderated_by)->toBe($admin->id);
    $this->actingAs($reader)->putJson("/api/v1/comments/{$id}", ['content' => 'Edit'])->assertJsonPath('comment.status', 'pending');
    $this->actingAs($admin)->postJson("/api/v1/comments/{$id}/reject")->assertJsonPath('comment.status', 'rejected');
});

test('commentaire invalide', function () {
    $this->actingAs(user())->postJson('/api/v1/comments', ['post_id' => 999])->assertJsonValidationErrors(['post_id', 'content']);
    $other = article()->comments()->create(['user_id' => user()->id, 'content' => 'a', 'status' => 'approved']);
    $this->postJson('/api/v1/comments', ['post_id' => article()->id, 'content' => 'b', 'parent_id' => $other->id])->assertJsonValidationErrors('parent_id');
    $this->postJson('/api/v1/comments', ['post_id' => article(['status' => 'draft'])->id, 'content' => 'b'])->assertForbidden();
});

test('seul l auteur modifie ou supprime son commentaire', function () {
    $owner = user();
    $comment = article()->comments()->create(['user_id' => $owner->id, 'content' => 'a', 'status' => 'approved']);
    $this->actingAs(user())->putJson("/api/v1/comments/{$comment->id}", ['content' => 'x'])->assertForbidden();
    $this->deleteJson("/api/v1/comments/{$comment->id}")->assertForbidden();
    $this->postJson("/api/v1/comments/{$comment->id}/like")->assertJsonPath('liked', true);
    $this->actingAs($owner)->deleteJson("/api/v1/comments/{$comment->id}")->assertOk();
    $this->assertSoftDeleted($comment);
});
