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

test('un auteur cree un article avec tags et slug unique', function () {
    $data = ['title' => 'Titre', 'content' => 'Texte', 'category_id' => Category::factory()->create()->id,
        'tags' => [Tag::create(['name' => 'PHP', 'slug' => 'php'])->id], 'status' => 'published'];
    $this->actingAs(user('writer'));
    $this->postJson('/api/v1/posts', $data)->assertCreated()->assertJsonPath('post.slug', 'titre');
    $this->postJson('/api/v1/posts', $data)->assertCreated()->assertJsonPath('post.slug', 'titre-1');
});

test('creation invalide ou interdite', function () {
    $this->actingAs(user())->postJson('/api/v1/posts', ['title' => 'x', 'content' => 'y', 'category_id' => Category::factory()->create()->id])->assertForbidden();
    $this->actingAs(user('writer'))->postJson('/api/v1/posts', ['status' => 'faux', 'category_id' => 999, 'tags' => [999]])
        ->assertJsonValidationErrors(['title', 'content', 'category_id', 'status', 'tags.0']);
});

test('filtres et tri non autorise ignore', function () {
    $post = article(['title' => 'Laravel']);
    article(['title' => 'Autre', 'content' => 'rien']);
    $this->getJson('/api/v1/posts?search=Laravel&order_by=password&direction=x')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/posts?category_id={$post->category_id}")->assertJsonCount(1, 'data');
});

test('article programme invisible puis visible', function () {
    $post = article(['published_at' => now()->addDay()]);
    $this->getJson('/api/v1/posts')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/posts/slug/{$post->slug}")->assertForbidden();
    $this->travel(2)->days();
    $this->getJson("/api/v1/posts/slug/{$post->slug}")->assertOk()->assertJsonPath('post.views_count', 1);
});

test('article inconnu', function () {
    $this->getJson('/api/v1/posts/slug/inconnu')->assertNotFound();
    $this->actingAs(user())->postJson('/api/v1/posts/999/like')->assertNotFound();
});

test('la modification cree une revision, reservee a l auteur', function () {
    $author = user('writer');
    $post = article(['user_id' => $author->id, 'title' => 'Avant']);
    $this->actingAs($author)->putJson("/api/v1/posts/{$post->id}", ['title' => 'Apres'])->assertOk();
    $this->getJson("/api/v1/posts/{$post->id}/revisions")->assertOk()->assertJsonPath('data.0.title', 'Avant');
    $this->actingAs(user('writer'))->getJson("/api/v1/posts/{$post->id}/revisions")->assertForbidden();
    $this->putJson("/api/v1/posts/{$post->id}", ['title' => 'Vol'])->assertForbidden();
    $this->deleteJson("/api/v1/posts/{$post->id}")->assertForbidden();
});

test('suppression logique', function () {
    $post = article();
    $this->actingAs(user('admin'))->deleteJson("/api/v1/posts/{$post->id}")->assertOk();
    $this->assertSoftDeleted($post);
    $this->getJson("/api/v1/posts/slug/{$post->slug}")->assertNotFound();
});

test('brouillons limites a leur auteur', function () {
    $author = user('writer');
    article(['status' => 'draft', 'user_id' => $author->id]);
    article(['status' => 'draft']);
    $this->actingAs($author)->getJson('/api/v1/posts/drafts')->assertJsonCount(1, 'data');
    $this->actingAs(user())->getJson('/api/v1/posts/drafts')->assertForbidden();
});

test('favoris', function () {
    $post = article();
    $this->actingAs(user());
    $this->postJson("/api/v1/posts/{$post->id}/bookmark")->assertJsonPath('bookmarked', true);
    $this->getJson('/api/v1/bookmarks')->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/posts/{$post->id}/bookmark")->assertJsonPath('bookmarked', false);
    $this->postJson('/api/v1/posts/'.article(['status' => 'draft'])->id.'/bookmark')->assertForbidden();
});

test('creation avec image', function () {
    $this->withoutMiddleware(\App\Http\Middleware\XssSanitizationMiddleware::class);
    Storage::fake('public');
    $this->actingAs(user('writer'))->post('/api/v1/posts', [
        'title' => 'Image',
        'content' => 'Texte',
        'category_id' => Category::factory()->create()->id,
        'image' => UploadedFile::fake()->create('a.png', 10, 'image/png'),
    ], ['Accept' => 'application/json'])->assertCreated();
});
