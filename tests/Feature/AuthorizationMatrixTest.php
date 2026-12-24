<?php

use App\Models\Category;
use App\Models\Report;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Chaque action est jouée par 5 profils : visiteur, lecteur, autre rédacteur,
 * propriétaire de la ressource, admin. Une ressource neuve à chaque cas.
 */
const ACTORS = ['visiteur', 'lecteur', 'redacteur', 'proprietaire', 'admin'];

function world(): array
{
    $owner = user('writer');
    $post = article(['user_id' => $owner->id]);
    $other = article(['user_id' => user('writer')->id]);
    $comment = $other->comments()->create(['user_id' => $owner->id, 'content' => 'a', 'status' => 'approved']);
    $target = user();

    return [
        'owner' => $owner,
        'post' => $post->id,
        'draft' => article(['user_id' => $owner->id, 'status' => 'draft'])->slug,
        'other' => $other->id,
        'comment' => $comment->id,
        'category' => Category::factory()->create()->id,
        'uniq' => $uniq = uniqid(),
        'tag' => Tag::create(['name' => "Libre {$uniq}", 'slug' => "libre-{$uniq}"])->id,
        'target' => $target->id,
        'report' => Report::forceCreate(['user_id' => $target->id, 'reportable_type' => $post->getMorphClass(),
            'reportable_id' => $post->id, 'reason' => 'x'])->id,
    ];
}

function actor(string $name, array $world): ?User
{
    return match ($name) {
        'visiteur' => null,
        'lecteur' => user(),
        'redacteur' => user('writer'),
        'proprietaire' => $world['owner'],
        'admin' => user('admin'),
    };
}

function fill_ids(string $text, array $world): string
{
    return preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($world[$m[1]] ?? $m[0]), $text);
}

// [méthode, url, données, statuts attendus dans l'ordre de ACTORS]
dataset('rest', [
    'creer un article' => ['POST', 'posts', ['title' => 't', 'content' => 'c', 'category_id' => '{category}'], [401, 403, 201, 201, 201]],
    'modifier un article' => ['PUT', 'posts/{post}', ['title' => 'n'], [401, 403, 403, 200, 200]],
    'supprimer un article' => ['DELETE', 'posts/{post}', [], [401, 403, 403, 200, 200]],
    'lire un brouillon' => ['GET', 'posts/slug/{draft}', [], [403, 403, 403, 200, 200]],
    'historique' => ['GET', 'posts/{post}/revisions', [], [401, 403, 403, 200, 200]],
    'creer une categorie' => ['POST', 'categories', ['name' => 'Neuve {uniq}'], [401, 403, 403, 403, 201]],
    'modifier une categorie' => ['PUT', 'categories/{category}', ['name' => 'Autre {uniq}'], [401, 403, 403, 403, 200]],
    'supprimer une categorie' => ['DELETE', 'categories/{category}', [], [401, 403, 403, 403, 200]],
    'creer un tag' => ['POST', 'tags', ['name' => 'Neuf {uniq}'], [401, 403, 201, 201, 201]],
    'modifier un tag' => ['PUT', 'tags/{tag}', ['name' => 'Autre {uniq}'], [401, 403, 403, 403, 200]],
    'supprimer un tag' => ['DELETE', 'tags/{tag}', [], [401, 403, 403, 403, 200]],
    'commenter' => ['POST', 'comments', ['post_id' => '{other}', 'content' => 'x'], [401, 201, 201, 201, 201]],
    'modifier un commentaire' => ['PUT', 'comments/{comment}', ['content' => 'n'], [401, 403, 403, 200, 403]],
    'supprimer un commentaire' => ['DELETE', 'comments/{comment}', [], [401, 403, 403, 200, 200]],
    'approuver' => ['POST', 'comments/{comment}/approve', [], [401, 403, 403, 403, 200]],
    'rejeter' => ['POST', 'comments/{comment}/reject', [], [401, 403, 403, 403, 200]],
    'voir les signalements' => ['GET', 'reports', [], [401, 403, 403, 403, 200]],
    'traiter un signalement' => ['POST', 'reports/{report}/resolve', [], [401, 403, 403, 403, 200]],
    'suspendre' => ['POST', 'users/{target}/ban', [], [401, 403, 403, 403, 200]],
    'reactiver' => ['POST', 'users/{target}/unban', [], [401, 403, 403, 403, 200]],
    'journal admin' => ['GET', 'admin/logs', [], [401, 403, 403, 403, 200]],
]);

test('droits REST', function (string $method, string $url, array $data, array $expected) {
    foreach (ACTORS as $i => $name) {
        $world = world();
        $this->app['auth']->forgetGuards();
        if ($user = actor($name, $world)) {
            $this->actingAs($user, 'sanctum');
        }
        $payload = array_map(fn ($v) => fill_ids($v, $world), $data);
        $status = $this->json($method, '/api/v1/'.fill_ids($url, $world), $payload)->status();

        expect($status)->toBe($expected[$i], "{$name} : {$method} {$url}");

    }
})->with('rest');

// [mutation, qui a le droit]
dataset('graphql', [
    ['createPost(title: "t", content: "c", category_id: {category}) { id }', ['redacteur', 'proprietaire', 'admin']],
    ['updatePost(id: {post}, title: "n") { id }', ['proprietaire', 'admin']],
    ['deletePost(id: {post})', ['proprietaire', 'admin']],
    ['createComment(post_id: {other}, content: "x") { id }', ['lecteur', 'redacteur', 'proprietaire', 'admin']],
    ['updateComment(id: {comment}, content: "n") { id }', ['proprietaire']],
    ['deleteComment(id: {comment})', ['proprietaire', 'admin']],
    ['approveComment(id: {comment}) { id }', ['admin']],
    ['rejectComment(id: {comment}) { id }', ['admin']],
    ['resolveReport(id: {report})', ['admin']],
    ['banUser(id: {target})', ['admin']],
    ['unbanUser(id: {target})', ['admin']],
]);

test('droits GraphQL', function (string $mutation, array $allowed) {
    foreach (ACTORS as $name) {
        $world = world();
        $this->app['auth']->forgetGuards();
        if ($user = actor($name, $world)) {
            $this->actingAs($user, 'sanctum');
        }
        $errors = $this->postJson('/graphql', ['query' => 'mutation { '.fill_ids($mutation, $world).' }'])->json('errors');

        if (in_array($name, $allowed, true)) {
            expect($errors)->toBeNull("{$name} : {$mutation}");
        } else {
            expect($errors[0]['message'] ?? null)->toBeIn(['Unauthenticated.', 'This action is unauthorized.', 'Action réservée aux administrateurs.'], "{$name} : {$mutation}");
        }
    }
})->with('graphql');
