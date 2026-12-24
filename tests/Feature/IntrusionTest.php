<?php

use App\Enums\UserRole;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

test('token falsifie ou absent', function (string $token) {
    user('admin')->createToken('t');
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->withToken($token)->postJson('/graphql', ['query' => 'mutation { banUser(id: 1) }'])
        ->assertJsonPath('errors.0.message', 'Unauthenticated.');
})->with(['', 'nimporte', '1|faux', "1|' OR '1'='1"]);

test('injection SQL sans effet', function (string $payload) {
    article();
    $encoded = urlencode($payload);
    $this->getJson("/api/v1/posts?search={$encoded}&order_by={$encoded}&direction={$encoded}")->assertOk();
    $this->getJson("/api/v1/posts/slug/{$encoded}")->assertNotFound();
    $this->postJson('/api/v1/auth/login', ['email' => $payload, 'password' => $payload])->assertUnprocessable();
    expect(Post::count())->toBe(1);
})->with(["' OR 1=1 --", '"; DROP TABLE posts; --', '1 UNION SELECT password FROM users']);

test('champs sensibles ignores', function () {
    $victim = user();
    $writer = user('writer');
    $this->actingAs($writer, 'sanctum');

    $this->putJson('/api/v1/auth/me', ['role' => 'admin', 'email' => 'vol@example.com', 'banned_at' => null, 'id' => $victim->id])->assertOk();
    expect($writer->fresh()->role)->toBe(UserRole::WRITER);
    expect($writer->fresh()->email)->not->toBe('vol@example.com');

    $category = App\Models\Category::factory()->create();
    $id = $this->postJson('/api/v1/posts', ['title' => 't', 'content' => 'c', 'category_id' => $category->id,
        'user_id' => $victim->id, 'views_count' => 999, 'slug' => 'choisi'])->assertCreated()->json('post.id');
    expect(Post::find($id)->only(['user_id', 'views_count', 'slug']))->toBe(['user_id' => $writer->id, 'views_count' => 0, 'slug' => 't']);

    $this->postJson('/api/v1/comments', ['post_id' => $id, 'content' => 'x', 'user_id' => $victim->id])
        ->assertCreated();
    expect(Post::find($id)->comments()->first()->user_id)->toBe($writer->id);
});

test('un lecteur ne force pas l approbation de son commentaire', function () {
    $this->actingAs(user(), 'sanctum')
        ->postJson('/api/v1/comments', ['post_id' => article()->id, 'content' => 'x', 'status' => 'approved'])
        ->assertJsonPath('comment.status', 'pending');
});

test('lien de verification modifie', function () {
    [$me, $other] = [User::factory()->unverified()->create(), User::factory()->unverified()->create()];
    $url = URL::temporarySignedRoute('verification.verify', now()->addMinute(), ['id' => $me->id, 'hash' => sha1($me->email)]);

    $this->getJson(str_replace("/verify/{$me->id}/", "/verify/{$other->id}/", $url))->assertForbidden();
    $this->travel(2)->minutes();
    $this->getJson($url)->assertForbidden();
    expect($other->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('un compte suspendu ne peut plus rien ecrire', function (string $method, string $url) {
    $banned = user('admin');
    $banned->forceFill(['banned_at' => now()])->save();
    $this->actingAs($banned, 'sanctum')->json($method, "/api/v1/{$url}")->assertForbidden();
})->with([['POST', 'posts'], ['POST', 'comments'], ['POST', 'categories'], ['PUT', 'auth/me'], ['GET', 'reports'], ['GET', 'auth/me']]);

test('commentaires d un article supprime : pas d erreur serveur', function () {
    $post = article();
    $owner = user();
    $comment = $post->comments()->create(['user_id' => $owner->id, 'content' => 'a', 'status' => 'approved']);
    $post->delete();

    $this->getJson("/api/v1/posts/{$post->id}/comments")->assertNotFound();
    foreach ([user(), $owner] as $user) {
        $this->actingAs($user, 'sanctum');
        expect($this->putJson("/api/v1/comments/{$comment->id}", ['content' => 'x'])->status())->toBeLessThan(500);
        expect($this->deleteJson("/api/v1/comments/{$comment->id}")->status())->toBeLessThan(500);
    }
});
