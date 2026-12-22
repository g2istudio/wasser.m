<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Runs behind a reverse proxy (Docker / eQuasar front proxy).
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Installer forms: keep the visitor's input and explain, instead of a bare "429 Too Many Requests" page.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->expectsJson() || ! $request->is('professionals/*', 'en/professionals/*')) {
                return null;
            }
            $minutes = max(1, (int) ceil((int) ($e->getHeaders()['Retry-After'] ?? 60) / 60));

            return back()->withInput()->withErrors(['throttle' => $request->is('en/*')
                ? "Too many attempts. Please try again in {$minutes} min."
                : "Zu viele Versuche. Bitte versuchen Sie es in {$minutes} Min. erneut."]);
        });
    })->create();
