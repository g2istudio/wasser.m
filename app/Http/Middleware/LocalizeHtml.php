<?php

namespace App\Http\Middleware;

use App\Support\HtmlLocalizer;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LocalizeHtml
{
    public function handle(Request $request, Closure $next, string $locale = 'de'): Response
    {
        app()->setLocale($locale);
        $response = $next($request);

        // German path of this page, e.g. "/products/x" for "/en/products/x".
        $path = $locale === 'en' ? (preg_replace('#^/en(?=/|$)#', '', $request->getPathInfo()) ?: '/') : $request->getPathInfo();

        if ($locale === 'en' && $response instanceof RedirectResponse) {
            $target = $response->getTargetUrl();
            $local = str_starts_with($target, url('/')) ? (substr($target, strlen(url('/'))) ?: '/') : $target;
            if (str_starts_with($local, '/') && ! str_starts_with($local, '/en/') && $local !== '/en' && ! str_starts_with($local, '//')) {
                $response->setTargetUrl(url(HtmlLocalizer::enPath($local)));
            }

            return $response;
        }

        $type = (string) $response->headers->get('Content-Type');
        if (($response->getStatusCode() < 300 || $response->getStatusCode() === 404) && str_contains($type, 'text/html') && is_string($content = $response->getContent()) && $content !== '') {
            $response->setContent(HtmlLocalizer::localize($content, $locale, $path));
            $response->headers->set('Content-Language', $locale);
        }

        return $response;
    }
}
