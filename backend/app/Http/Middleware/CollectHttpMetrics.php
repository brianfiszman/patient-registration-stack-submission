<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\MetricsStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Records bounded HTTP request metrics for the Laravel application.
 *
 * Labels are limited to method, route template URI and status code so values
 * such as patient data or arbitrary URL segments never become metric labels.
 */
final class CollectHttpMetrics
{
    public function __construct(private readonly MetricsStore $metrics) {}

    public function handle(Request $request, Closure $next): Response
    {
        $start = hrtime(true);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            if (! $this->shouldSkip($request)) {
                $this->record($request, 500, $this->elapsedSeconds($start));
            }

            throw $exception;
        }

        if (! $this->shouldSkip($request)) {
            $this->record($request, $response->getStatusCode(), $this->elapsedSeconds($start));
        }

        return $response;
    }

    private function record(Request $request, int $status, float $durationSeconds): void
    {
        $route = $request->route()?->uri();
        $route = is_string($route) && $route !== '' ? $route : 'unmatched';

        $this->metrics->observeHttp($request->method(), $route, $status, $durationSeconds);
    }

    private function shouldSkip(Request $request): bool
    {
        $path = trim($request->path(), '/');

        return $path === 'metrics'
            || $path === 'up'
            || $path === 'health';
    }

    private function elapsedSeconds(int $start): float
    {
        return (hrtime(true) - $start) / 1_000_000_000;
    }
}
