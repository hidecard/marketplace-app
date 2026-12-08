<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Set the application locale from the `marketplace-locale` cookie
     * (written by the client language toggle) or the Accept-Language
     * header, falling back to English.
     *
     * The locale lives client-side in localStorage; the cookie is the
     * bridge that lets the server see it. Server-rendered strings
     * (flash messages, validation messages) are still English until
     * lang/en + lang/my translation files exist — this middleware is the
     * path that will make those translations take effect. It already
     * powers the shared `locale` Inertia prop.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie('marketplace-locale');
        if (! in_array($locale, ['en', 'my'], true)) {
            $locale = str_starts_with((string) $request->header('Accept-Language', ''), 'my') ? 'my' : 'en';
        }
        App::setLocale($locale);

        return $next($request);
    }
}
