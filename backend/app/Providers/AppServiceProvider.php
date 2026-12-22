<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\MetricsStore;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use SplObjectStorage;
use Throwable;

final class AppServiceProvider extends ServiceProvider
{
    /** @var SplObjectStorage<object, int> */
    private SplObjectStorage $jobStartedAt;

    public function register(): void
    {
        $this->jobStartedAt = new SplObjectStorage;
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        FormRequest::failOnUnknownFields(true);

        Date::use(CarbonImmutable::class);

        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->jobStartedAt[$event->job] = hrtime(true);
            $this->logQueueJob($event->job, 'processing');
        });

        Event::listen(JobProcessed::class, function (JobProcessed $event): void {
            $this->recordQueueJob($event->connectionName, $event->job->getQueue(), false);
            $this->logQueueJob($event->job, 'processed');
        });

        Event::listen(JobFailed::class, function (JobFailed $event): void {
            $this->recordQueueJob($event->connectionName, $event->job->getQueue(), true);
            $this->logQueueJob($event->job, 'failed', $event->exception);
        });
    }

    private function recordQueueJob(string $connection, ?string $queue, bool $failed): void
    {
        $this->app->make(MetricsStore::class)->recordQueueJob(
            $connection,
            $queue !== null && $queue !== '' ? $queue : 'default',
            $failed,
        );
    }

    private function logQueueJob(Job $job, string $status, ?Throwable $exception = null): void
    {
        $startedAt = $this->jobStartedAt->contains($job) ? $this->jobStartedAt[$job] : null;

        if ($status !== 'processing' && $startedAt !== null) {
            $this->jobStartedAt->detach($job);
        }

        $queue = $job->getQueue();
        $context = [
            'job' => $job->resolveName(),
            'queue' => $queue !== null && $queue !== '' ? $queue : 'default',
            'attempt' => $job->attempts(),
            'duration_ms' => $status !== 'processing' && $startedAt !== null
                ? round((hrtime(true) - $startedAt) / 1_000_000, 2)
                : 0.0,
            'status' => $status,
            'request_id' => Context::get('request_id'),
            'trace_id' => Context::get('trace_id'),
        ];

        if ($exception !== null) {
            $context['exception'] = $exception::class;
            $context['exception_trace'] = $this->exceptionTrace($exception);
        }

        $message = 'queue.job.'.$status;

        if ($status === 'failed') {
            Log::error($message, $context);

            return;
        }

        Log::info($message, $context);
    }

    /**
     * Safe exception frames (file:line only; no exception message or args).
     *
     * @return list<string>
     */
    private function exceptionTrace(Throwable $exception): array
    {
        $frames = [];

        foreach (array_slice($exception->getTrace(), 0, 10) as $frame) {
            if (! isset($frame['file'])) {
                continue;
            }

            $frames[] = $frame['file'].':'.($frame['line'] ?? 0);
        }

        if ($frames === []) {
            $frames[] = $exception->getFile().':'.$exception->getLine();
        }

        return $frames;
    }
}
