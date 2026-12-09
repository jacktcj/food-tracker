<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hosts like Render sit behind an HTTPS proxy. Trust its X-Forwarded-*
        // headers so Laravel knows the page is HTTPS and builds https:// links.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // When a form fails for a reason the user can fix by trying again, send
        // them back to the form with what they typed and a message, instead of
        // an error page. (Pages that only show something keep the error pages
        // in resources/views/errors.)
        $backToForm = fn (Request $request, string $message) => back()
            ->withInput($request->except(['_token', 'password', 'password_confirmation']))
            ->withErrors(['form' => $message]);

        $exceptions->render(function (HttpException $e, Request $request) use ($backToForm) {
            if ($request->isMethod('GET') || $request->expectsJson()) {
                return null;
            }

            return match ($e->getStatusCode()) {
                // Session expired (CSRF token mismatch), e.g. the form was left open for hours.
                419 => $request->routeIs('logout')
                    ? redirect()->route('login')
                    : $backToForm($request, 'Your session expired, so nothing was saved. Please try again.'),
                // Too many login attempts.
                429 => $backToForm($request, 'Too many attempts. Wait '.($e->getHeaders()['Retry-After'] ?? 60).' seconds, then try again.'),
                default => null,
            };
        });

        // The database didn't answer or refused the change. It is still logged.
        $exceptions->render(function (QueryException $e, Request $request) use ($backToForm) {
            if ($request->isMethod('GET') || $request->expectsJson()) {
                return null;
            }

            return $backToForm($request, 'Something went wrong and nothing was saved. Please try again in a moment.');
        });
    })->create();
