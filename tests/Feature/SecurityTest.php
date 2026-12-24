<?php

use App\Enums\PostStatus;
use App\Enums\UserRole;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function gql($test, string $query)
{
    return $test->postJson('/graphql', ['query' => $query]);
}

test('on ne peut pas s inscrire comme admin', function () {
    $this->postJson('/api/v1/auth/register', ['name' => 'x', 'email' => 'x@example.com', 'password' => 'Motdepasse1!', 'role' => 'admin'])
        ->assertCreated();

    expect(User::firstWhere('email', 'x@example.com')->role)->toBe(UserRole::READER);
});

test('graphql masque brouillons et emails', function () {
    $draft = Post::factory()->create(['status' => PostStatus::DRAFT]);
    Post::factory()->create();

    gql($this, "{ post(slug: \"{$draft->slug}\") { title } }")->assertJsonPath('data.post', null);
    gql($this, '{ posts { data { author { email } } } }')
        ->assertJsonCount(1, 'data.posts.data')
        ->assertJsonPath('data.posts.data.0.author.email', null);
});

test('graphql exige une authentification et respecte les roles', function () {
    $post = Post::factory()->create();
    $mutation = "mutation { deletePost(id: {$post->id}) }";

    gql($this, $mutation)->assertJsonPath('errors.0.message', 'Unauthenticated.');
    $this->actingAs(User::factory()->create(), 'sanctum');
    gql($this, $mutation)->assertJsonStructure(['errors']);
    expect($post->fresh()->trashed())->toBeFalse();
});

test('commentaire graphql en attente puis like refuse', function () {
    $post = Post::factory()->create();
    $this->actingAs(User::factory()->create(), 'sanctum');

    gql($this, "mutation { createComment(post_id: {$post->id}, content: \"Salut\") { status } }")
        ->assertJsonPath('data.createComment.status', 'pending');
    gql($this, 'mutation { toggleCommentLike(id: '.Comment::first()->id.') { liked } }')->assertJsonStructure(['errors']);
});

test('graphql cree un article et le supprime logiquement', function () {
    $category = App\Models\Category::factory()->create();
    $this->actingAs(User::factory()->create(['role' => UserRole::WRITER]), 'sanctum');

    gql($this, "mutation { createPost(title: \"Titre\", content: \"Texte\", category_id: {$category->id}, status: PUBLISHED) { status } }")
        ->assertJsonPath('data.createPost.status', 'PUBLISHED');
    gql($this, 'mutation { deletePost(id: '.Post::first()->id.') }')->assertJsonPath('data.deletePost', true);
    $this->assertSoftDeleted('posts', ['title' => 'Titre']);
});

test('graphql refuse alias multiples et requetes groupees', function () {
    gql($this, 'mutation { a: deletePost(id: 1) b: deletePost(id: 2) }')->assertStatus(400);
    $this->postJson('/graphql', [['query' => '{ tags { id } }']])->assertStatus(400);
});
