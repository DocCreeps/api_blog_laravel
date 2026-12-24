<?php

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/* Actions personnelles : interdites au visiteur, permises à tout rôle connecté. */
dataset('roles', ['reader', 'writer', 'admin']);

dataset('actions personnelles', [
    'aimer un article' => ['POST', 'posts/{post}/like', 200],
    'favori' => ['POST', 'posts/{post}/bookmark', 200],
    'aimer un commentaire' => ['POST', 'comments/{comment}/like', 200],
    'suivre une categorie' => ['POST', 'categories/{category}/follow', 200],
    'suivre un auteur' => ['POST', 'users/{author}/follow', 200],
    'mes favoris' => ['GET', 'bookmarks', 200],
    'mes notifications' => ['GET', 'notifications', 200],
    'mon profil' => ['GET', 'auth/me', 200],
    'mon export' => ['GET', 'auth/me/export', 200],
]);

function scene(): array
{
    $author = user('writer');
    $post = article(['user_id' => $author->id]);
    $comment = $post->comments()->create(['user_id' => $author->id, 'content' => 'a', 'status' => 'approved']);

    return ['post' => $post->id, 'comment' => $comment->id, 'category' => $post->category_id, 'author' => $author->id];
}

function path(string $url, array $ids): string
{
    return '/api/v1/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) $ids[$m[1]], $url);
}

test('visiteur refuse', function (string $method, string $url) {
    $this->json($method, path($url, scene()))->assertUnauthorized();
})->with('actions personnelles');

test('role connecte autorise', function (string $method, string $url, int $status, string $role) {
    $ids = scene();
    $this->actingAs($me = user($role), 'sanctum');
    $me->withAccessToken($me->createToken('t')->accessToken);
    $this->json($method, path($url, $ids))->assertStatus($status);
})->with('actions personnelles')->with('roles');

test('brouillons : liste reservee aux redacteurs et admins', function (string $role, int $status) {
    $this->actingAs(user($role), 'sanctum')->getJson('/api/v1/posts/drafts')->assertStatus($status);
})->with([['reader', 403], ['writer', 200], ['admin', 200]]);

test('actions sur un brouillon d autrui refusees', function (string $action) {
    $draft = article(['status' => 'draft']);
    $this->actingAs(user(), 'sanctum')->postJson("/api/v1/posts/{$draft->id}/{$action}", ['reason' => 'x'])->assertForbidden();
})->with(['like', 'bookmark', 'report']);

test('commentaire non approuve : ni like ni signalement', function (string $status, string $action) {
    $comment = article()->comments()->create(['user_id' => user()->id, 'content' => 'a', 'status' => $status]);
    $this->actingAs(user(), 'sanctum')->postJson("/api/v1/comments/{$comment->id}/{$action}", ['reason' => 'x'])->assertNotFound();
})->with(['pending', 'rejected'])->with(['like', 'report']);

test('graphql : actions personnelles selon le visiteur ou le connecte', function (string $operation) {
    $ids = scene();
    $query = preg_replace_callback('/\{(post|comment|category|author)\}/', fn ($m) => (string) $ids[$m[1]], $operation);

    $this->postJson('/graphql', ['query' => $query])->assertJsonPath('errors.0.message', 'Unauthenticated.');
    $this->actingAs(user(), 'sanctum');
    expect($this->postJson('/graphql', ['query' => $query])->json('errors'))->toBeNull();
})->with([
    'mutation { togglePostLike(id: {post}) { liked } }',
    'mutation { toggleCommentLike(id: {comment}) { liked } }',
    'mutation { toggleBookmark(post_id: {post}) }',
    'mutation { toggleFollowCategory(id: {category}) }',
    'mutation { toggleFollowUser(id: {author}) }',
    'mutation { reportPost(id: {post}, reason: "x") }',
    'mutation { reportComment(id: {comment}, reason: "x") }',
    'mutation { updateProfile(bio: "x") { id } }',
    '{ bookmarks { data { id } } }',
    '{ notifications { data { id } } }',
]);
