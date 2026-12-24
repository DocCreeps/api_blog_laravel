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

test('l admin gere categories et tags', function (string $type, string $key) {
    $this->actingAs(user('admin'));
    $id = $this->postJson("/api/v1/{$type}", ['name' => 'Web'])->assertCreated()->json("{$key}.id");
    $this->getJson("/api/v1/{$type}")->assertOk()->assertJsonCount(1, $type);
    $this->getJson("/api/v1/{$type}/{$id}")->assertOk();
    $this->putJson("/api/v1/{$type}/{$id}", ['name' => 'Mobile'])->assertOk()->assertJsonPath("{$key}.slug", 'mobile');
    $this->deleteJson("/api/v1/{$type}/{$id}")->assertOk();
    $this->getJson("/api/v1/{$type}/{$id}")->assertNotFound();
    // Le nom d'un élément supprimé logiquement reste réservé
    $this->postJson("/api/v1/{$type}", ['name' => 'Mobile'])->assertJsonValidationErrors('name');
})->with([['categories', 'category'], ['tags', 'tag']]);

test('un lecteur ne gere pas la taxonomie', function (string $type) {
    $this->actingAs(user())->postJson("/api/v1/{$type}", ['name' => 'Web'])->assertForbidden();
    $this->postJson("/api/v1/{$type}", [])->assertJsonValidationErrors('name');
})->with(['categories', 'tags']);

test('suivre une categorie', function () {
    $category = Category::factory()->create();
    $this->actingAs(user());
    $this->postJson("/api/v1/categories/{$category->id}/follow")->assertJsonPath('following', true);
    $this->assertDatabaseCount('category_follows', 1);
    $this->postJson("/api/v1/categories/{$category->id}/follow")->assertJsonPath('following', false);
});
