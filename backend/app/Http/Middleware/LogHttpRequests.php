<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Emits one structured access log line for every non-probe HTTP request and
 * exposes a validated or generated X-Request-Id response header.
 *
 * The request id is also stored in Laravel Context so queued jobs dispatched
 * during the request inherit it alongside trace_id/span_id.
 */
final class LogHttpRequests
{
    private const REQUEST_ID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/';

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $this->resolveRequestId($request);
        $request->attributes->set('request_id', $requestId);
        Context::add('request_id', $requestId);

        $start = hrtime(true);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            if (! $this->shouldSkip($request)) {
                $this->log($request, 500, $start, $requestId);
            }

            throw $exception;
        }

        if (! $this->shouldSkip($request)) {
            $this->log($request, $response->getStatusCode(), $start, $requestId);
        }

        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }

    private function resolveRequestId(Request $request): string
    {
        $incoming = trim((string) $request->header('X-Request-Id', ''));

        if (preg_match(self::REQUEST_ID_PATTERN, $incoming) === 1) {
            return $incoming;
        }

        return bin2hex(random_bytes(16));
    }

    private function log(Request $request, int $status, int $start, string $requestId): void
    {
        $path = $request->path();
        $path = $path === '/' ? '/' : '/'.ltrim($path, '/');
        $route = $request->route()?->uri();
        $route = is_string($route) && $route !== '' ? $route : 'unmatched';

        Log::info('http.request', [
            'request_id' => $requestId,
            'method' => $request->method(),
            'path' => $path,
            'route' => $route,
            'status' => $status,
            'duration_ms' => round((hrtime(true) - $start) / 1_000_000, 2),
            'trace_id' => Context::get('trace_id'),
        ]);
    }

    private function shouldSkip(Request $request): bool
    {
        $path = trim($request->path(), '/');

        return $path === 'metrics'
            || $path === 'up'
            || $path === 'health';
    }
}
