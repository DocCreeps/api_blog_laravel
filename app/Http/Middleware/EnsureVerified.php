<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Email non vérifié : lecture et gestion du compte uniquement. */
class EnsureVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = $request->isMethodSafe() || $request->is('api/v1/auth/*');

        abort_unless($allowed || $request->user()?->hasVerifiedEmail(), 403, 'Email non vérifié.');

        return $next($request);
    }
}
