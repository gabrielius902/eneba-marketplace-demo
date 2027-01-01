<?php

use App\Http\Middleware\BrowserHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(BrowserHeaders::class);
        if (env('RENDER_EXTERNAL_URL')) {
            $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);
        }
        $middleware->redirectGuestsTo(fn (Request $request) => '/login?next='.urlencode($request->getPathInfo()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Database errors can include SQL bindings and full rows, including buyer data and keys.
        $exceptions->report(function (PDOException $error) {
            Log::error('Database operation failed.', [
                'exception_type' => $error::class,
                'sqlstate' => $error->getCode(),
            ]);
        })->stop();

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
