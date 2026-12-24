<?php

namespace App\Providers;

use App\Models\AdminLog;
use App\Models\Comment;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \App\Repositories\Contracts\PostRepositoryInterface::class,
            \App\Repositories\Eloquent\PostRepository::class
        );
        $this->app->bind(
            \App\Repositories\Contracts\CommentRepositoryInterface::class,
            \App\Repositories\Eloquent\CommentRepository::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->symbols());

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user('sanctum')?->id ?: $request->ip()));

        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('app.frontend_url'), '/')
            .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));

        \Dedoc\Scramble\Scramble::afterOpenApiGenerated(function (\Dedoc\Scramble\Support\Generator\OpenApi $openApi) {
            $openApi->secure(\Dedoc\Scramble\Support\Generator\SecurityScheme::http('bearer'));
        });

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Journal des actions d'administration
        User::updated(function (User $user) {
            if ($user->wasChanged('banned_at')) {
                AdminLog::record($user->banned_at ? 'ban' : 'unban', $user);
            }
        });
        Comment::updated(function (Comment $comment) {
            if ($comment->wasChanged('status') && $comment->moderated_at) {
                AdminLog::record('comment_'.$comment->status->value, $comment);
            }
        });
        Report::updated(function (Report $report) {
            if ($report->wasChanged('resolved_at')) {
                AdminLog::record('resolve_report', $report);
            }
        });

        // Expose l'enum PHP PostStatus au schéma GraphQL (DRAFT, PUBLISHED, ARCHIVED)
        app(\Nuwave\Lighthouse\Schema\TypeRegistry::class)->register(
            new \GraphQL\Type\Definition\PhpEnumType(\App\Enums\PostStatus::class)
        );
    }
}
