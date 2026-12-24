<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Notifie les abonnés quand un article programmé devient visible
Artisan::command('posts:notify', function () {
    \App\Models\Post::published()->whereNull('notified_at')->get()->each->notifyFollowers();
})->purpose('Notifier les nouveaux articles');

\Illuminate\Support\Facades\Schedule::command('posts:notify')->everyMinute();
\Illuminate\Support\Facades\Schedule::command('sanctum:prune-expired --hours=24')->daily();
\Illuminate\Support\Facades\Schedule::command('app:backup')->dailyAt('03:00');
