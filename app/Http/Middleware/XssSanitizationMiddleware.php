<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Mews\Purifier\Facades\Purifier;

class XssSanitizationMiddleware
{
    protected array $except = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->input();

        array_walk_recursive($input, function (&$value, $key) {
            if (in_array($key, $this->except, true)) {
                return;
            }

            if (is_string($value)) {
                $value = Purifier::clean($value, ['AutoFormat.AutoParagraph' => false]);
            }
        });

        $request->merge($input);

        return $next($request);
    }
}
