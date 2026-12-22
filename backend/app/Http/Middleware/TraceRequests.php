<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tracing\Span;
use App\Support\Tracing\Tracer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Creates a SERVER span for each HTTP request and exports it once the response
 * has been sent. Probe and scrape endpoints are excluded so they do not flood
 * the trace store.
 *
 * The trace id is added to the log context so Loki lines can be linked back to
 * the corresponding trace in Grafana.
 */
final class TraceRequests
{
    public function __construct(private readonly Tracer $tracer) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->tracer->enabled() || $this->shouldSkip($request)) {
            return $next($request);
        }

        $path = '/'.ltrim($request->path(), '/');
        $span = $this->tracer->startSpan(
            $request->method().' '.$path,
            Span::KIND_SERVER,
            [
                'http.request.method' => $request->method(),
                'url.path' => $path,
                'client.address' => (string) $request->ip(),
                'user_agent.original' => substr((string) $request->userAgent(), 0, 200),
            ],
            $request->header('traceparent'),
        );

        if ($span !== null) {
            $request->attributes->set('trace_span', $span);
            Context::add([
                'trace_id' => $span->traceId,
                'span_id' => $span->spanId,
            ]);
        }

        try {
            return $next($request);
        } catch (Throwable $exception) {
            if ($span !== null && ! $span->isEnded()) {
                $span->setStatus(Span::STATUS_ERROR, $exception->getMessage());
                $span->setAttributes([
                    'http.response.status_code' => 500,
                    'exception.type' => $exception::class,
                    'exception.message' => substr($exception->getMessage(), 0, 500),
                ]);
                $this->tracer->endSpan($span);
                $this->tracer->flush();
            }

            throw $exception;
        }
    }

    public function terminate(Request $request, Response $response): void
    {
        $span = $request->attributes->get('trace_span');

        if (! $span instanceof Span || $span->isEnded()) {
            return;
        }

        $status = $response->getStatusCode();
        $route = $request->route()?->uri();

        $span->setAttribute('http.response.status_code', $status);

        if (is_string($route) && $route !== '') {
            $span->setAttribute('http.route', '/'.ltrim($route, '/'));
        }

        if ($status >= 500) {
            $span->setStatus(Span::STATUS_ERROR, 'HTTP '.$status);
        }

        $this->tracer->endSpan($span);
        $this->tracer->flush();
    }

    private function shouldSkip(Request $request): bool
    {
        $path = trim($request->path(), '/');

        return $path === 'metrics'
            || $path === 'up'
            || $path === 'health';
    }
}
