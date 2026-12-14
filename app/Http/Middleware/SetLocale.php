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
        $headerLocale = $request->header('Accept-Language');
        $locale = null;

        if ($headerLocale) {
            $primary = strtolower(substr(trim(explode(',', $headerLocale)[0]), 0, 2));
            if (in_array($primary, self::SUPPORTED, true)) {
                $locale = $primary;
            }
        }

        if (! $locale && $request->user() && in_array($request->user()->locale, self::SUPPORTED, true)) {
            $locale = $request->user()->locale;
        }

        $finalLocale = $locale ?? config('app.locale', 'en');
        App::setLocale($finalLocale);

        $response = $next($request);
        $response->headers->set('Content-Language', $finalLocale);

        return $response;
    }
}
