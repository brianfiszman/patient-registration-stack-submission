<?php

declare(strict_types=1);

use App\Http\Middleware\CollectHttpMetrics;
use App\Http\Middleware\LogHttpRequests;
use App\Http\Middleware\TraceRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(TraceRequests::class);
        $middleware->append(CollectHttpMetrics::class);
        $middleware->append(LogHttpRequests::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(static function (Response $response, Throwable $exception, Request $request): Response {
            $requestId = $request->attributes->get('request_id');

            if (is_string($requestId) && $requestId !== '' && ! $response->headers->has('X-Request-Id')) {
                $response->headers->set('X-Request-Id', $requestId);
            }

            return $response;
        });
    })->create();
