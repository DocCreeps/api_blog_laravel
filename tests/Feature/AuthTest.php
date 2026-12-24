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

function account(array $override = []): array
{
    return ['name' => 'Doc', 'email' => 'doc@example.com', 'password' => 'Motdepasse1!', ...$override];
}

test('inscription puis connexion, profil et deconnexion', function () {
    $this->postJson('/api/v1/auth/register', account())->assertCreated()->assertJsonPath('user.name', 'Doc');
    $token = $this->postJson('/api/v1/auth/login', account())->assertOk()->json('token');
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
    $this->assertDatabaseCount('personal_access_tokens', 1);
});

test('inscription invalide', function (array $override, string $field) {
    user()->update(['email' => 'pris@example.com']);
    $this->postJson('/api/v1/auth/register', account($override))->assertJsonValidationErrors($field);
})->with([
    'nom vide' => [['name' => ''], 'name'],
    'email invalide' => [['email' => 'abc'], 'email'],
    'email deja pris' => [['email' => 'pris@example.com'], 'email'],
    'mot de passe court' => [['password' => '123'], 'password'],
]);

test('mauvais mot de passe puis limitation', function () {
    for ($i = 0; $i < 6; $i++) {
        $this->postJson('/api/v1/auth/login', account())->assertUnprocessable();
    }
    $this->postJson('/api/v1/auth/login', account())->assertTooManyRequests();
});

test('les routes privees exigent une authentification', function (string $method, string $url) {
    $this->json($method, "/api/v1/{$url}")->assertUnauthorized();
})->with([
    ['GET', 'auth/me'], ['PUT', 'auth/me'], ['POST', 'posts'], ['POST', 'comments'], ['POST', 'categories'],
    ['POST', 'tags'], ['GET', 'bookmarks'], ['GET', 'notifications'], ['GET', 'reports'], ['GET', 'posts/drafts'],
]);

test('mise a jour du profil avec avatar', function () {
    $f = UploadedFile::fake()->create('a.png', 10, 'image/png');
    dump(PHP_VERSION, $f->getError(), $f->isValid(), $f->getPathname());
    Storage::fake('public');
    $this->actingAs(user())->put('/api/v1/auth/me', ['bio' => 'Dev', 'avatar' => UploadedFile::fake()->create('a.png', 10, 'image/png')], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('user.bio', 'Dev');
});

test('profil invalide', function () {
    $this->actingAs(user())->putJson('/api/v1/auth/me', ['bio' => str_repeat('a', 1001)])->assertJsonValidationErrors('bio');
});
