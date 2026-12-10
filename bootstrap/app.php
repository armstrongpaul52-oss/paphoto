<?php

use App\Http\Middleware\EnsureUserIsNotBlocked;
use App\Http\Middleware\PromoteApiToken;
use App\Support\Visitor;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The consent choice is written by the browser, so the server reads it as plain text.
        $middleware->encryptCookies(except: [Visitor::CONSENT_COOKIE]);
        $middleware->api(prepend: [PromoteApiToken::class]);
        $middleware->appendToGroup('web', EnsureUserIsNotBlocked::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Tell API clients whether a token arrived at all, to tell a stripped header from a bad token.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => $e->getMessage(),
                'reason' => $request->bearerToken() === null ? 'no_token_received' : 'token_not_recognised',
            ], 401);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
