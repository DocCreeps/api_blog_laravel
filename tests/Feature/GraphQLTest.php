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

function graph($test, string $query)
{
    return $test->postJson('/graphql', ['query' => $query]);
}

test('lecture publique', function () {
    $post = article();
    article(['published_at' => now()->addDay()]);
    graph($this, '{ posts { data { id comments { id } likes_count } } categories { name } }')->assertJsonCount(1, 'data.posts.data');
    graph($this, "{ post(slug: \"{$post->slug}\") { title status } me { id } }")
        ->assertJsonPath('data.post.status', 'PUBLISHED')->assertJsonPath('data.me', null);
});

test('mutations de l auteur', function () {
    $author = user('writer');
    $post = article(['user_id' => $author->id]);
    $this->actingAs($author, 'sanctum');
    graph($this, "mutation { updatePost(id: {$post->id}, title: \"Neuf\") { title } }")->assertJsonPath('data.updatePost.title', 'Neuf');
    $id = graph($this, "mutation { createComment(post_id: {$post->id}, content: \"Ok\") { id } }")->json('data.createComment.id');
    graph($this, "mutation { updateComment(id: {$id}, content: \"Edit\") { content } }")->assertJsonPath('data.updateComment.content', 'Edit');
    graph($this, "mutation { toggleCommentLike(id: {$id}) { count } }")->assertJsonPath('data.toggleCommentLike.count', 1);
    graph($this, "mutation { togglePostLike(id: {$post->id}) { liked } }")->assertJsonPath('data.togglePostLike.liked', true);
    graph($this, "mutation { deleteComment(id: {$id}) }")->assertJsonPath('data.deleteComment', true);
});

test('erreurs de validation et d acces', function () {
    $this->actingAs(user('writer'), 'sanctum');
    graph($this, 'mutation { createPost(title: "", content: "x", category_id: 999) { id } }')
        ->assertJsonStructure(['errors' => [['extensions' => ['validation' => ['title', 'category_id']]]]]);
    graph($this, 'mutation { updatePost(id: '.article()->id.', title: "vol") { id } }')->assertJsonStructure(['errors']);
});

test('requetes abusives rejetees', function (string $query) {
    $response = graph($this, $query)->assertJsonStructure(['errors']);
    // Un rejet volontaire, pas un plantage
    expect($response->json('errors.0.message'))->not->toBe('Internal server error');
})->with([
    'syntaxe' => '{',
    'champ inconnu' => '{ tags { secret } }',
    'mot de passe' => '{ posts { data { author { password } } } }',
    'trop d alias' => '{ a: tags { id } b: tags { id } c: tags { id } d: tags { id } e: tags { id } f: tags { id } }',
    'fragment racine' => 'query { ...F } fragment F on Query { tags { id } }',
    'trop complexe' => '{ posts(first: 50) { data { comments(first: 50) { replies(first: 50) { id } } } } }',
]);

test('GET refuse', function () {
    $this->getJson('/graphql?query={tags{id}}')->assertStatus(400);
});
