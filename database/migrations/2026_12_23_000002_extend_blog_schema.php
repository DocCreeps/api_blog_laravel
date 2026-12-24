<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            $t->string('excerpt', 500)->nullable();
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamp('notified_at')->nullable();
            $t->unsignedBigInteger('views_count')->default(0);
        });
        // Les articles déjà publiés ne doivent ni disparaître ni notifier
        DB::table('posts')->where('status', 'published')
            ->update(['published_at' => DB::raw('created_at'), 'notified_at' => now()]);

        Schema::table('posts', function (Blueprint $t) {
            $t->dropForeign(['category_id']);
            $t->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
        });

        Schema::table('comments', function (Blueprint $t) {
            $t->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('moderated_at')->nullable();
            $t->timestamp('notified_at')->nullable();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('bio', 1000)->nullable();
            $t->string('avatar_path')->nullable();
            $t->timestamp('banned_at')->nullable();
        });

        Schema::rename('follow_categorie', 'category_follows');

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        Schema::create('bookmarks', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->primary(['user_id', 'post_id']);
        });

        Schema::create('reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->morphs('reportable');
            $t->string('reason', 500);
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'reportable_type', 'reportable_id']);
        });

        Schema::create('post_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->longText('content');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['post_revisions', 'reports', 'bookmarks', 'notifications'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::rename('category_follows', 'follow_categorie');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['bio', 'avatar_path', 'banned_at']));
        Schema::table('comments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('moderated_by');
            $t->dropColumn(['moderated_at', 'notified_at']);
        });
        Schema::table('posts', function (Blueprint $t) {
            $t->dropForeign(['category_id']);
            $t->foreign('category_id')->references('id')->on('categories')->cascadeOnDelete();
            $t->dropIndex(['published_at']);
            $t->dropColumn(['excerpt', 'published_at', 'notified_at', 'views_count']);
        });
    }
};
