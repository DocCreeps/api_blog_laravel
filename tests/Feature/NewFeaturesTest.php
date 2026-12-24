<?php

use App\Models\AdminLog;
use App\Models\Post;
use App\Models\User;
use App\Notifications\BlogNotification;
use App\Notifications\EmailChange;
use App\Services\TwoFactor;
use App\Support\Image;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function totp(User $user, int $offset = 0): string
{
    return app(TwoFactor::class)->codeAt($user->fresh()->two_factor_secret, intdiv(now()->getTimestamp(), 30) + $offset);
}

test('les notifications passent par la file', function () {
    expect(new BlogNotification('x', []))->toBeInstanceOf(ShouldQueue::class);
});

test('totp conforme a la RFC 6238', function () {
    expect(app(TwoFactor::class)->codeAt('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1))->toBe('287082');
});

test('2fa : activation, connexion, rejeu et code de secours', function () {
    $admin = user('admin');
    $token = $admin->createToken('t')->plainTextToken;
    $this->withToken($token)->postJson('/api/v1/auth/2fa/setup', ['password' => 'password'])->assertOk();
    $this->postJson('/api/v1/auth/2fa/confirm', ['code' => 'abcdef'])->assertUnprocessable();
    $codes = $this->postJson('/api/v1/auth/2fa/confirm', ['code' => totp($admin)])->assertOk()->json('recovery_codes');

    $login = ['email' => $admin->email, 'password' => 'password'];
    $this->postJson('/api/v1/auth/login', $login)->assertJsonValidationErrors('code');
    $this->travel(2)->minutes();
    $code = totp($admin);
    $this->postJson('/api/v1/auth/login', [...$login, 'code' => $code])->assertOk();
    $this->postJson('/api/v1/auth/login', [...$login, 'code' => $code])->assertUnprocessable();
    $this->postJson('/api/v1/auth/login', [...$login, 'code' => $codes[0]])->assertOk();
    $this->travel(2)->minutes();
    $this->postJson('/api/v1/auth/login', [...$login, 'code' => $codes[0]])->assertUnprocessable();
});

test('2fa reservee aux admins', function () {
    $this->actingAs(user('writer'), 'sanctum')->postJson('/api/v1/auth/2fa/setup', ['password' => 'password'])->assertForbidden();
});

test('admin sans 2fa bloque quand elle est obligatoire', function () {
    config(['auth.admin_2fa_required' => true]);
    $this->actingAs(user('admin'), 'sanctum');
    $this->getJson('/api/v1/admin/users')->assertForbidden();
    $this->postJson('/graphql', ['query' => '{ reports { data { id } } }'])->assertForbidden();
    $this->getJson('/api/v1/auth/me')->assertOk();
});

test('changement d email', function () {
    Notification::fake();
    $me = user();
    $this->actingAs($me, 'sanctum');
    $this->postJson('/api/v1/auth/email/change', ['email' => user()->email, 'password' => 'password'])->assertJsonValidationErrors('email');
    $this->postJson('/api/v1/auth/email/change', ['email' => 'neuf@example.com', 'password' => 'faux'])->assertJsonValidationErrors('password');
    $this->postJson('/api/v1/auth/email/change', ['email' => 'neuf@example.com', 'password' => 'password'])->assertOk();

    $url = null;
    Notification::assertSentOnDemand(EmailChange::class, function ($n) use (&$url) {
        return (bool) ($url = $n->url);
    });
    Notification::assertSentTo($me, EmailChange::class);
    expect($me->fresh()->email)->not->toBe('neuf@example.com');

    $this->getJson($url.'x')->assertForbidden();
    $this->getJson($url)->assertOk();
    expect($me->fresh()->email)->toBe('neuf@example.com');
    $this->getJson($url)->assertForbidden();
});

test('corbeille : restauration et droits', function () {
    $author = user('writer');
    $post = article(['user_id' => $author->id]);
    $post->delete();
    $url = "/api/v1/trash/posts/{$post->id}/restore";

    $this->actingAs(user('writer'), 'sanctum')->postJson($url)->assertForbidden();
    $this->getJson('/api/v1/trash/posts')->assertJsonPath('total', 0);
    $this->getJson('/api/v1/trash/tags')->assertForbidden();
    $this->actingAs($author, 'sanctum')->getJson('/api/v1/trash/posts')->assertJsonPath('total', 1);
    $this->postJson($url)->assertOk();
    expect(Post::find($post->id))->not->toBeNull();
    $this->postJson($url)->assertNotFound();
});

test('gestion des utilisateurs', function () {
    [$admin, $reader] = [user('admin'), user()];
    $this->actingAs($reader, 'sanctum')->getJson('/api/v1/admin/users')->assertForbidden();
    $this->putJson("/api/v1/admin/users/{$reader->id}/role", ['role' => 'admin'])->assertForbidden();

    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/users?role=reader')->assertJsonPath('total', 1);
    $this->putJson("/api/v1/admin/users/{$reader->id}/role", ['role' => 'writer'])->assertOk();
    $this->putJson("/api/v1/admin/users/{$reader->id}/role", ['role' => 'roi'])->assertJsonValidationErrors('role');
    $this->putJson("/api/v1/admin/users/{$admin->id}/role", ['role' => 'reader'])->assertUnprocessable();
    expect($reader->fresh()->role->value)->toBe('writer');
    expect(AdminLog::where('action', 'role_writer')->count())->toBe(1);
});

test('image redimensionnee et sans metadonnees', function () {
    Storage::fake('public');
    $source = UploadedFile::fake()->image('a.jpg', 3000, 1000);
    // Insère un bloc EXIF factice juste après le marqueur de début JPEG
    $data = file_get_contents($source->getRealPath());
    $exif = "Exif\0\0POSITION-GPS-SECRETE";
    file_put_contents($source->getRealPath(), substr($data, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($data, 2));

    $stored = Storage::disk('public')->get($path = Image::store($source, 'posts', 1600));
    expect($stored)->not->toContain('POSITION-GPS');
    expect(getimagesizefromstring($stored)[0])->toBe(1600);
});

test('fausse image refusee', function () {
    Storage::fake('public');
    $this->actingAs(user(), 'sanctum')
        ->post('/api/v1/auth/me', ['_method' => 'PUT', 'avatar' => UploadedFile::fake()->create('a.png', 10, 'image/png')], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors('image');
});

test('documentation OpenAPI generee', function () {
    Gate::define('viewApiDocs', fn (?User $user = null) => true);
    $paths = $this->getJson('/docs/api.json')->assertOk()->json('paths');
    expect(array_keys($paths))->toContain('/v1/posts', '/v1/admin/users', '/v1/auth/2fa/setup');
});

test('sauvegarde : commande pg_dump sans mot de passe en argument', function () {
    $this->app->useStoragePath($directory = sys_get_temp_dir().'/backup-'.uniqid());
    $original = config('database.default');
    config(['database.default' => 'pgsql', 'database.connections.pgsql.password' => 'secret']);
    Process::fake();

    $this->artisan('app:backup')->assertSuccessful();
    config(['database.default' => $original]);
    Process::assertRan(fn ($process) => $process->command[0] === 'pg_dump' && ! in_array('secret', $process->command, true));
    File::deleteDirectory($directory);
});
