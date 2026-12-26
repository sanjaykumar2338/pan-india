<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: ['webhooks/razorpay']);
        $middleware->web(append: [\App\Http\Middleware\PreventPageCaching::class]);
        $middleware->redirectGuestsTo(fn (\Illuminate\Http\Request $request) => route($request->routeIs('admin.*') ? 'admin.login' : 'login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['api_token']);
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $exception, \Illuminate\Http\Request $request) {
            if ($response->getStatusCode() !== 419 || $request->expectsJson() || ! $request->routeIs('admin.*', 'agent.*')) {
                return $response;
            }

            return redirect()->route($request->routeIs('admin.*') ? 'admin.login' : 'login')
                ->with('status', 'Your session has expired. Please sign in again.');
        });
    })->create();
