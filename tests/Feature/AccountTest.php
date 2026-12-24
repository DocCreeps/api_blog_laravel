<?php

use App\Models\AdminLog;
use App\Models\User;
use App\Notifications\QueuedResetPassword as ResetPassword;
use App\Notifications\QueuedVerifyEmail as VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

const STRONG = 'Motdepasse1!';

function secured(): User
{
    return User::factory()->create(['password' => STRONG]);
}

test('mots de passe faibles refuses', function (string $password) {
    $this->postJson('/api/v1/auth/register', ['name' => 'a', 'email' => 'a@example.com', 'password' => $password])
        ->assertJsonValidationErrors('password');
})->with([
    'trop court' => 'Aa1!aaaaaaa',
    'sans chiffre' => 'Motdepasse!!',
    'sans majuscule' => 'motdepasse1!',
    'sans minuscule' => 'MOTDEPASSE1!',
    'sans special' => 'Motdepasse12',
]);

test('inscription puis verification de l email', function () {
    Notification::fake();
    $this->postJson('/api/v1/auth/register', ['name' => 'a', 'email' => 'a@example.com', 'password' => STRONG])->assertCreated();
    $user = User::firstWhere('email', 'a@example.com');
    Notification::assertSentTo($user, VerifyEmail::class);

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/posts/'.article()->id.'/like')->assertForbidden();
    $this->postJson('/graphql', ['query' => 'mutation { updateProfile(bio: "x") { id } }'])->assertForbidden();

    $params = ['id' => $user->id, 'hash' => sha1($user->email)];
    $this->getJson(route('verification.verify', $params))->assertForbidden();
    $this->getJson(URL::temporarySignedRoute('verification.verify', now()->addHour(), $params))->assertOk();
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('mot de passe oublie puis reinitialise', function () {
    Notification::fake();
    $user = secured();
    $user->createToken('t');
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'inconnu@example.com'])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
    Notification::assertSentTo($user, ResetPassword::class);

    $data = ['email' => $user->email, 'password' => 'Nouveau-mdp-2026', 'password_confirmation' => 'Nouveau-mdp-2026'];
    $this->postJson('/api/v1/auth/reset-password', [...$data, 'token' => 'faux'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/reset-password', [...$data, 'token' => Password::createToken($user)])->assertOk();
    expect(Hash::check('Nouveau-mdp-2026', $user->fresh()->password))->toBeTrue();
    $this->assertDatabaseCount('personal_access_tokens', 0);
});

test('changement de mot de passe revoque les autres sessions', function () {
    $user = secured();
    $user->createToken('autre');
    $token = $user->createToken('courant')->plainTextToken;
    $data = ['password' => 'Nouveau-mdp-2026', 'password_confirmation' => 'Nouveau-mdp-2026'];

    $this->withToken($token)->putJson('/api/v1/auth/password', [...$data, 'current_password' => 'faux'])->assertJsonValidationErrors('current_password');
    $this->withToken($token)->putJson('/api/v1/auth/password', [...$data, 'current_password' => STRONG])->assertOk();
    $this->assertDatabaseCount('personal_access_tokens', 1);
});

test('un token expire est refuse', function () {
    $token = secured()->createToken('t')->plainTextToken;
    $this->travel(8)->days();
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

test('export puis suppression du compte', function () {
    $user = secured();
    $post = article(['user_id' => $user->id]);
    $token = $user->createToken('t')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/auth/me/export')->assertOk()->assertJsonCount(1, 'posts');
    $this->withToken($token)->deleteJson('/api/v1/auth/me', ['password' => 'faux'])->assertUnprocessable();
    $this->withToken($token)->deleteJson('/api/v1/auth/me', ['password' => STRONG])->assertOk();
    expect($user->fresh()->name)->toBe('Compte supprimé');
    expect($post->fresh())->not->toBeNull();
    $this->assertDatabaseCount('personal_access_tokens', 0);
});

test('journal admin', function () {
    [$admin, $target] = [user('admin'), user()];
    $this->actingAs($admin, 'sanctum')->postJson("/api/v1/users/{$target->id}/ban")->assertOk();
    $this->getJson('/api/v1/admin/logs')->assertOk()->assertJsonPath('data.0.action', 'ban');
    expect(AdminLog::count())->toBe(1);
    $this->actingAs(user(), 'sanctum')->getJson('/api/v1/admin/logs')->assertForbidden();
});

test('limite globale de l api', function () {
    for ($i = 0; $i < 60; $i++) {
        $this->getJson('/api/v1/tags')->assertOk();
    }
    $this->getJson('/api/v1/tags')->assertTooManyRequests();
});

test('cors limite au front', function () {
    $this->getJson('/api/v1/tags', ['Origin' => 'https://mechant.example'])
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
});
