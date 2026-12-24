<?php

use App\Models\Category;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function send($test, string $query)
{
    return $test->postJson('/graphql', ['query' => $query]);
}

test('le script est retire en REST et en GraphQL', function () {
    $category = Category::factory()->create();
    $this->actingAs(user('writer'), 'sanctum');
    $dirty = 'Salut<script>alert(1)</script>';

    $this->postJson('/api/v1/posts', ['title' => $dirty, 'content' => $dirty, 'category_id' => $category->id])
        ->assertCreated()->assertJsonPath('post.title', 'Salut')->assertJsonPath('post.content', 'Salut');
    send($this, "mutation { createPost(title: \"{$dirty}\", content: \"x\", category_id: {$category->id}) { title } }")
        ->assertJsonPath('data.createPost.title', 'Salut');
});

test('compte non verifie : lecture seule', function () {
    $this->actingAs(App\Models\User::factory()->unverified()->create(), 'sanctum');
    $this->getJson('/api/v1/bookmarks')->assertOk();
    $this->postJson('/api/v1/comments', ['post_id' => article()->id, 'content' => 'x'])->assertForbidden();
    $this->postJson('/api/v1/auth/email/resend')->assertOk();
});

test('la deconnexion invalide le token', function () {
    $token = user()->createToken('t')->plainTextToken;
    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

test('ressources inexistantes', function (string $method, string $url) {
    $this->actingAs(user('admin'), 'sanctum')->json($method, "/api/v1/{$url}")->assertNotFound();
})->with([
    ['GET', 'categories/999'], ['GET', 'tags/999'], ['DELETE', 'posts/999'], ['DELETE', 'comments/999'],
    ['POST', 'users/999/ban'], ['POST', 'reports/999/resolve'], ['GET', 'posts/999/comments'],
]);

test('un admin ne peut pas supprimer son compte', function () {
    $this->actingAs(user('admin'), 'sanctum')->deleteJson('/api/v1/auth/me', ['password' => 'password'])->assertUnprocessable();
});

test('supprimer une categorie garde ses articles', function () {
    $post = article();
    $this->actingAs(user('admin'), 'sanctum')->deleteJson("/api/v1/categories/{$post->category_id}")->assertOk();
    $this->getJson("/api/v1/posts/slug/{$post->slug}")->assertOk();
});

test('graphql refuse de toucher au contenu d autrui', function () {
    $post = article();
    $comment = $post->comments()->create(['user_id' => user()->id, 'content' => 'a', 'status' => 'approved']);
    $this->actingAs(user('writer'), 'sanctum');

    foreach (["updatePost(id: {$post->id}, title: \"x\") { id }", "deletePost(id: {$post->id})",
        "updateComment(id: {$comment->id}, content: \"x\") { id }", "deleteComment(id: {$comment->id})"] as $mutation) {
        send($this, "mutation { {$mutation} }")->assertJsonPath('errors.0.message', 'This action is unauthorized.');
    }
});
