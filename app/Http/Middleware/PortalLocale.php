<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Language of the brand portal: the visitor's choice (?lang=en), else the browser's, else German. */
class PortalLocale
{
    public const LOCALES = ['de', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $asked = $request->query('lang');
        if (in_array($asked, self::LOCALES, true)) {
            $request->session()->put('portal_locale', $asked);
        }
        $locale = $request->session()->get('portal_locale')
            ?? ($request->header('Accept-Language') ? $request->getPreferredLanguage(self::LOCALES) : 'de');
        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
