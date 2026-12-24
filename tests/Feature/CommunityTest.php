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

test('les abonnes sont notifies une seule fois', function () {
    [$author, $fan] = [user('writer'), user()];
    $this->actingAs($fan)->postJson("/api/v1/users/{$author->id}/follow")->assertJsonPath('following', true);
    $post = article(['user_id' => $author->id]);
    $post->update(['title' => 'Nouveau']);
    expect($fan->notifications()->count())->toBe(1);

    $id = $fan->notifications()->first()->id;
    $this->actingAs(user())->postJson("/api/v1/notifications/{$id}/read")->assertNotFound();
    $this->actingAs($fan)->postJson("/api/v1/notifications/{$id}/read")->assertOk();
    $this->getJson('/api/v1/notifications')->assertJsonPath('total', 1);
});

test('article programme notifie par la commande', function () {
    [$author, $fan] = [user('writer'), user()];
    $fan->following()->attach($author);
    article(['user_id' => $author->id, 'published_at' => now()->addHour()]);
    expect($fan->notifications()->count())->toBe(0);
    $this->travel(2)->hours();
    $this->artisan('posts:notify')->assertSuccessful();
    expect($fan->notifications()->count())->toBe(1);
});

test('une reponse approuvee notifie l auteur du commentaire', function () {
    [$post, $first] = [article(), user()];
    $parent = $post->comments()->create(['user_id' => $first->id, 'content' => 'a', 'status' => 'approved']);
    $post->comments()->create(['user_id' => user()->id, 'content' => 'b', 'parent_id' => $parent->id, 'status' => 'approved']);
    expect($first->notifications()->count())->toBe(1);
});

test('on ne se suit pas soi meme', function () {
    $me = user();
    $this->actingAs($me)->postJson("/api/v1/users/{$me->id}/follow")->assertUnprocessable();
});

test('signalement et traitement', function () {
    $post = article();
    $this->actingAs(user());
    $this->postJson("/api/v1/posts/{$post->id}/report", [])->assertJsonValidationErrors('reason');
    $this->postJson("/api/v1/posts/{$post->id}/report", ['reason' => 'spam'])->assertCreated();
    $this->postJson("/api/v1/posts/{$post->id}/report", ['reason' => 'spam'])->assertUnprocessable();
    $this->getJson('/api/v1/reports')->assertForbidden();
    $this->actingAs(user('admin'))->getJson('/api/v1/reports')->assertJsonPath('total', 1);
    $this->postJson('/api/v1/reports/'.Report::first()->id.'/resolve')->assertOk();
    $this->getJson('/api/v1/reports')->assertJsonPath('total', 0);
});

test('suspension d un compte', function () {
    [$admin, $bad] = [user('admin'), user()];
    $bad->createToken('t');
    $this->actingAs($admin)->postJson("/api/v1/users/{$bad->id}/ban")->assertOk();
    $this->assertDatabaseCount('personal_access_tokens', 0);
    $this->postJson('/api/v1/auth/login', ['email' => $bad->email, 'password' => 'password'])->assertUnprocessable();
    $this->actingAs($bad->fresh())->getJson('/api/v1/bookmarks')->assertForbidden();
    $this->actingAs($bad->fresh(), 'sanctum')->postJson('/graphql', ['query' => '{ tags { id } }'])->assertForbidden();
    $this->actingAs($admin)->postJson("/api/v1/users/{$admin->id}/ban")->assertUnprocessable();
    $this->postJson("/api/v1/users/{$bad->id}/unban")->assertOk();
});
