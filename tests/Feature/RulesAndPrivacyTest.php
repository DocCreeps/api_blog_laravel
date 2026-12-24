<?php

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('champs invalides', function (string $role, string $method, string $url, array $data, string $field) {
    Category::factory()->create(['name' => 'Prise']);
    Tag::create(['name' => 'Pris', 'slug' => 'pris']);
    $me = user($role);
    $post = article(['user_id' => $me->id]);
    $comment = $post->comments()->create(['user_id' => $me->id, 'content' => 'a', 'status' => 'approved']);
    $url = str_replace(['{post}', '{comment}'], [$post->id, $comment->id], $url);

    $this->actingAs($me, 'sanctum')->json($method, "/api/v1/{$url}", $data)->assertJsonValidationErrors($field);
})->with([
    'categorie en double' => ['admin', 'POST', 'categories', ['name' => 'Prise'], 'name'],
    'categorie trop longue' => ['admin', 'POST', 'categories', ['name' => str_repeat('a', 256)], 'name'],
    'tag en double' => ['admin', 'POST', 'tags', ['name' => 'Pris'], 'name'],
    'tag vide' => ['admin', 'POST', 'tags', ['name' => ''], 'name'],
    'statut inconnu' => ['writer', 'PUT', 'posts/{post}', ['status' => 'faux'], 'status'],
    'extrait trop long' => ['writer', 'PUT', 'posts/{post}', ['excerpt' => str_repeat('a', 501)], 'excerpt'],
    'date invalide' => ['writer', 'PUT', 'posts/{post}', ['published_at' => 'demain?'], 'published_at'],
    'categorie inconnue' => ['writer', 'PUT', 'posts/{post}', ['category_id' => 999], 'category_id'],
    'commentaire vide' => ['reader', 'PUT', 'comments/{comment}', ['content' => ''], 'content'],
    'motif trop long' => ['reader', 'POST', 'posts/{post}/report', ['reason' => str_repeat('a', 501)], 'reason'],
    'nom vide' => ['reader', 'PUT', 'auth/me', ['name' => ''], 'name'],
]);

test('connexion et reinitialisation incompletes', function (string $url, array $fields) {
    $this->postJson("/api/v1/auth/{$url}", [])->assertJsonValidationErrors($fields);
})->with([
    ['login', ['email', 'password']],
    ['forgot-password', ['email']],
    ['reset-password', ['token', 'email', 'password']],
]);

test('la liste publique ne montre que les articles publies', function () {
    article();
    article(['status' => 'draft']);
    article(['status' => 'archived']);
    article(['published_at' => now()->addDay()]);
    article()->delete();

    $this->getJson('/api/v1/posts')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson('/graphql', ['query' => '{ posts { data { id } } }'])->assertJsonCount(1, 'data.posts.data');
});

test('ni email ni mot de passe dans les reponses publiques', function () {
    $author = user('writer');
    $post = article(['user_id' => $author->id]);
    $post->comments()->create(['user_id' => $author->id, 'content' => 'a', 'status' => 'approved']);

    foreach (['posts', "posts/slug/{$post->slug}", "posts/{$post->id}/comments", 'categories', 'tags'] as $url) {
        $body = $this->getJson("/api/v1/{$url}")->assertOk()->getContent();
        expect($body)->not->toContain($author->email)->not->toContain('"password"')->not->toContain('remember_token');
    }
});

test('l export ne contient que ses propres donnees', function () {
    article(['title' => 'Secret']);
    $me = user();
    $token = $me->createToken('t')->plainTextToken;

    expect($this->withToken($token)->getJson('/api/v1/auth/me/export')->getContent())->not->toContain('Secret');
});

test('les listes personnelles sont cloisonnees', function () {
    [$a, $b] = [user(), user()];
    $a->bookmarks()->attach(article()->id);
    $this->actingAs($b, 'sanctum')->getJson('/api/v1/bookmarks')->assertJsonCount(0, 'data');
});

test('en tetes de securite', function () {
    $this->getJson('/api/v1/tags')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('limite sur mot de passe oublie', function () {
    Notification::fake();
    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'a@example.com'])->assertOk();
    }
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'a@example.com'])->assertTooManyRequests();
});

test('une modification sans changement de texte ne cree pas de revision', function () {
    $post = article();
    $post->update(['status' => 'archived']);
    expect($post->revisions()->count())->toBe(0);
});
