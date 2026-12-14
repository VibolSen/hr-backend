<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    private const SUPPORTED = ['en', 'km'];

    public function handle(Request $request, Closure $next): Response
    {
        $rawHeader = trim((string) $request->header('Accept-Language', ''));
        $locale = null;

        // 1. Exact explicit locale header (e.g. "en" or "km" from frontend API client)
        $lowerRaw = strtolower($rawHeader);
        if (in_array($lowerRaw, self::SUPPORTED, true)) {
            $locale = $lowerRaw;
        }

        // 2. Authenticated user's saved DB locale preference
        $user = $request->user() ?? $request->user('sanctum');
        if (! $locale && $user && in_array($user->locale, self::SUPPORTED, true)) {
            $locale = $user->locale;
        }

        // 3. Fallback to primary language tag in multi-tag Accept-Language header
        if (! $locale && $rawHeader !== '') {
            $primary = strtolower(substr(trim(explode(',', $rawHeader)[0]), 0, 2));
            if (in_array($primary, self::SUPPORTED, true)) {
                $locale = $primary;
            }
        }

        $finalLocale = $locale ?? config('app.locale', 'en');
        App::setLocale($finalLocale);

        $response = $next($request);
        $response->headers->set('Content-Language', $finalLocale);

        return $response;
    }
}
