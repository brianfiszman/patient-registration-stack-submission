<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Tracing\Span;
use App\Support\Tracing\Tracer;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use SplObjectStorage;

/**
 * Wires the lightweight OpenTelemetry tracer into database queries and queue
 * jobs, and propagates W3C trace context from the HTTP request into queued
 * jobs through the queue payload.
 */
final class TracingServiceProvider extends ServiceProvider
{
    /** @var SplObjectStorage<object, Span> */
    private SplObjectStorage $jobSpans;

    public function register(): void
    {
        $this->jobSpans = new SplObjectStorage;

        $this->app->singleton(Tracer::class, static fn (): Tracer => new Tracer(
            enabled: (bool) config('telemetry.enabled'),
            endpoint: (string) config('telemetry.endpoint'),
            serviceName: (string) config('telemetry.service_name'),
            sampleRatio: (float) config('telemetry.sample_ratio'),
            timeoutMs: (int) config('telemetry.timeout_ms'),
        ));
    }

    public function boot(): void
    {
        $tracer = $this->app->make(Tracer::class);

        if (! $tracer->enabled()) {
            return;
        }

        Queue::createPayloadUsing(static function () use ($tracer): array {
            $traceparent = $tracer->traceparent();

            return $traceparent === null ? [] : ['traceparent' => $traceparent];
        });

        DB::listen(function (QueryExecuted $query) use ($tracer): void {
            if ($tracer->current() === null) {
                return;
            }

            $span = $tracer->startSpan(
                $this->queryName($query->sql),
                Span::KIND_CLIENT,
                [
                    'db.system.name' => 'postgresql',
                    'db.namespace' => $query->connection->getDatabaseName(),
                    'db.operation.name' => strtoupper((string) strtok(ltrim($query->sql), ' ')),
                    'db.query.text' => substr($query->sql, 0, 500),
                    'db.query.duration_ms' => round((float) $query->time, 3),
                ],
            );

            $tracer->endSpan($span);
        });

        Event::listen(JobProcessing::class, function (JobProcessing $event) use ($tracer): void {
            $payload = $event->job->payload();
            $traceparent = is_array($payload) && is_string($payload['traceparent'] ?? null)
                ? $payload['traceparent']
                : null;
            $jobName = $event->job->resolveName();

            $span = $tracer->startSpan(
                'queue '.$jobName,
                Span::KIND_CONSUMER,
                [
                    'messaging.system' => 'laravel',
                    'messaging.operation.name' => 'process',
                    'messaging.destination.name' => $event->job->getQueue() ?: 'default',
                    'messaging.message.id' => (string) ($event->job->uuid() ?? ''),
                    'code.function.name' => $jobName,
                ],
                $traceparent,
            );

            if ($span !== null) {
                $this->jobSpans[$event->job] = $span;
                Context::add([
                    'trace_id' => $span->traceId,
                    'span_id' => $span->spanId,
                ]);
            }
        });

        Event::listen(JobProcessed::class, function (JobProcessed $event) use ($tracer): void {
            $this->finishJobSpan($event->job, $tracer);
        });

        Event::listen(JobFailed::class, function (JobFailed $event) use ($tracer): void {
            $this->finishJobSpan($event->job, $tracer, $event->exception->getMessage());
        });
    }

    private function finishJobSpan(object $job, Tracer $tracer, ?string $message = null): ?Span
    {
        if (! $this->jobSpans->contains($job)) {
            return null;
        }

        /** @var Span $span */
        $span = $this->jobSpans[$job];
        $this->jobSpans->detach($job);

        if ($message !== null) {
            $span->setStatus(Span::STATUS_ERROR, $message);
            $span->setAttribute('exception.message', substr($message, 0, 500));
        }

        $tracer->endSpan($span);
        $tracer->flush();

        return $span;
    }

    private function queryName(string $sql): string
    {
        $operation = strtoupper((string) strtok(ltrim($sql), ' '));

        if (preg_match('/\b(?:from|into|update|join)\s+"?([a-zA-Z0-9_.]+)"?/i', $sql, $matches) === 1) {
            return $operation.' '.$matches[1];
        }

        return $operation !== '' ? $operation : 'SQL';
    }
}
