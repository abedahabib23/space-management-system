<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uses the language the visitor picked (kept in a cookie, so it survives sign-out),
 * or the default `app.locale` when there is none or it isn't supported.
 */
class SetLocale
{
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie(self::COOKIE);

        if (is_string($locale) && in_array($locale, config('app.locales'), true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
