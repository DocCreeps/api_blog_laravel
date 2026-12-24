<?php

use App\Models\Category;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('public'));

function fakeFile(string $name = 'a.png', int $kb = 10, string $mime = 'image/png'): UploadedFile
{
    return UploadedFile::fake()->create($name, $kb, $mime);
}

function postForm(array $extra = []): array
{
    return ['title' => 'Image', 'content' => 'Texte', 'category_id' => Category::factory()->create()->id, ...$extra];
}

test('image d article : creation puis remplacement', function () {
    $this->actingAs(user('writer'));
    $id = $this->post('/api/v1/posts', postForm(['image' => UploadedFile::fake()->image('a.png')]), ['Accept' => 'application/json'])
        ->assertCreated()->json('post.id');
    $first = Post::find($id)->image_path;
    Storage::disk('public')->assertExists($first);

    $this->post("/api/v1/posts/{$id}", ['_method' => 'PUT', 'image' => UploadedFile::fake()->image('b.png')], ['Accept' => 'application/json'])->assertOk();
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists(Post::find($id)->image_path);
});

test('image d article refusee', function (string $name, int $kb, string $mime) {
    $this->actingAs(user('writer'))
        ->post('/api/v1/posts', postForm(['image' => fakeFile($name, $kb, $mime)]), ['Accept' => 'application/json'])
        ->assertJsonValidationErrors('image');
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with([
    'pdf' => ['a.pdf', 10, 'application/pdf'],
    'php' => ['a.php', 10, 'application/x-php'],
    'svg' => ['a.svg', 10, 'image/svg+xml'],
    'trop lourde' => ['a.png', 2049, 'image/png'],
]);

test('avatar refuse', function (string $name, int $kb, string $mime) {
    $this->actingAs(user())
        ->post('/api/v1/auth/me', ['_method' => 'PUT', 'avatar' => fakeFile($name, $kb, $mime)], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors('avatar');
})->with([
    'pdf' => ['a.pdf', 10, 'application/pdf'],
    'trop lourd' => ['a.png', 1025, 'image/png'],
]);
