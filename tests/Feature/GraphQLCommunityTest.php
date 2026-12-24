<?php

use App\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function run_gql($test, string $query)
{
    return $test->postJson('/graphql', ['query' => $query]);
}

test('profil, favoris, notifications et suivis', function () {
    [$author, $fan] = [user('writer'), user()];
    $this->actingAs($fan, 'sanctum');
    run_gql($this, "mutation { toggleFollowUser(id: {$author->id}) }")->assertJsonPath('data.toggleFollowUser', true);
    $post = article(['user_id' => $author->id]);

    run_gql($this, "mutation { toggleBookmark(post_id: {$post->id}) }")->assertJsonPath('data.toggleBookmark', true);
    run_gql($this, '{ bookmarks { data { id } } }')->assertJsonCount(1, 'data.bookmarks.data');
    $id = run_gql($this, '{ notifications { data { id kind post_id } } }')
        ->assertJsonPath('data.notifications.data.0.kind', 'new_post')->json('data.notifications.data.0.id');
    run_gql($this, "mutation { readNotification(id: \"{$id}\") }")->assertJsonPath('data.readNotification', true);
    run_gql($this, "mutation { toggleFollowCategory(id: {$post->category_id}) }")->assertJsonPath('data.toggleFollowCategory', true);
    run_gql($this, 'mutation { updateProfile(bio: "Dev") { bio } }')->assertJsonPath('data.updateProfile.bio', 'Dev');
});

test('revisions reservees a l auteur', function () {
    $author = user('writer');
    $post = article(['user_id' => $author->id, 'title' => 'Avant']);
    $post->update(['title' => 'Apres']);
    $query = "{ postRevisions(post_id: {$post->id}) { data { title } } }";

    $this->actingAs($author, 'sanctum');
    run_gql($this, $query)->assertJsonPath('data.postRevisions.data.0.title', 'Avant');
    $this->actingAs(user(), 'sanctum');
    run_gql($this, $query)->assertJsonStructure(['errors']);
});

test('signalement et moderation', function () {
    [$post, $reader, $admin] = [article(), user(), user('admin')];
    $comment = $post->comments()->create(['user_id' => user()->id, 'content' => 'a', 'status' => 'pending']);

    $this->actingAs($reader, 'sanctum');
    $report = "mutation { reportPost(id: {$post->id}, reason: \"spam\") }";
    run_gql($this, $report)->assertJsonPath('data.reportPost', true);
    run_gql($this, $report)->assertJsonStructure(['errors' => [['extensions' => ['validation' => ['reason']]]]]);
    foreach (['{ reports { data { id } } }', "mutation { approveComment(id: {$comment->id}) { id } }", "mutation { banUser(id: {$admin->id}) }"] as $forbidden) {
        run_gql($this, $forbidden)->assertJsonStructure(['errors']);
    }
    expect($comment->fresh()->status->value)->toBe('pending');

    $this->actingAs($admin, 'sanctum');
    run_gql($this, "mutation { approveComment(id: {$comment->id}) { status } }")->assertJsonPath('data.approveComment.status', 'approved');
    run_gql($this, "mutation { rejectComment(id: {$comment->id}) { status } }")->assertJsonPath('data.rejectComment.status', 'rejected');
    run_gql($this, 'mutation { resolveReport(id: '.Report::first()->id.') }')->assertJsonPath('data.resolveReport', true);
    run_gql($this, "mutation { banUser(id: {$reader->id}) }")->assertJsonPath('data.banUser', true);
    expect($reader->fresh()->banned_at)->not->toBeNull();
    run_gql($this, "mutation { unbanUser(id: {$reader->id}) }")->assertJsonPath('data.unbanUser', true);
    run_gql($this, 'mutation { banUser(id: 999) }')->assertJsonPath('errors.0.message', 'Ressource introuvable.');
});

test('les champs prives exigent une authentification', function (string $query) {
    run_gql($this, $query)->assertJsonPath('errors.0.message', 'Unauthenticated.');
})->with([
    '{ bookmarks { data { id } } }',
    '{ notifications { data { id } } }',
    '{ reports { data { id } } }',
    'mutation { updateProfile(bio: "x") { id } }',
    'mutation { banUser(id: 1) }',
]);
