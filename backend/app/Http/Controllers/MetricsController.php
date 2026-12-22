<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\MetricsStore;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class MetricsController
{
    public function __invoke(MetricsStore $metrics): Response
    {
        $snapshot = $metrics->snapshot();
        $connection = (string) config('queue.default', 'database');

        $lines = [];
        $http = $snapshot['http'];
        ksort($http);

        $lines[] = '# HELP laravel_http_requests_total Total HTTP requests handled by the Laravel application.';
        $lines[] = '# TYPE laravel_http_requests_total counter';

        foreach ($http as $key => $values) {
            [$method, $route, $status] = array_pad(explode('|', (string) $key, 3), 3, 'unknown');
            $labels = sprintf(
                'method="%s",route="%s",status="%s"',
                $this->escape($method),
                $this->escape($route),
                $this->escape($status),
            );
            $lines[] = sprintf('laravel_http_requests_total{%s} %d', $labels, (int) ($values['count'] ?? 0));
        }

        $lines[] = '# HELP laravel_http_request_duration_seconds HTTP request duration in seconds.';
        $lines[] = '# TYPE laravel_http_request_duration_seconds summary';

        foreach ($http as $key => $values) {
            [$method, $route, $status] = array_pad(explode('|', (string) $key, 3), 3, 'unknown');
            $labels = sprintf(
                'method="%s",route="%s",status="%s"',
                $this->escape($method),
                $this->escape($route),
                $this->escape($status),
            );
            $lines[] = sprintf('laravel_http_request_duration_seconds_sum{%s} %.6F', $labels, (float) ($values['duration'] ?? 0.0));
            $lines[] = sprintf('laravel_http_request_duration_seconds_count{%s} %d', $labels, (int) ($values['count'] ?? 0));
        }

        $queue = $snapshot['queue'];
        $defaultKey = $connection.'|default';

        if (! isset($queue[$defaultKey])) {
            $queue[$defaultKey] = ['processed' => 0, 'failed' => 0];
        }

        ksort($queue);

        $lines[] = '# HELP laravel_queue_jobs_processed_total Total queue jobs processed successfully.';
        $lines[] = '# TYPE laravel_queue_jobs_processed_total counter';

        foreach ($queue as $key => $values) {
            [$queueConnection, $queueName] = array_pad(explode('|', (string) $key, 2), 2, 'default');
            $labels = sprintf(
                'connection="%s",queue="%s"',
                $this->escape($queueConnection),
                $this->escape($queueName),
            );
            $lines[] = sprintf('laravel_queue_jobs_processed_total{%s} %d', $labels, (int) ($values['processed'] ?? 0));
        }

        $lines[] = '# HELP laravel_queue_jobs_failed_total Total queue jobs that failed.';
        $lines[] = '# TYPE laravel_queue_jobs_failed_total counter';

        foreach ($queue as $key => $values) {
            [$queueConnection, $queueName] = array_pad(explode('|', (string) $key, 2), 2, 'default');
            $labels = sprintf(
                'connection="%s",queue="%s"',
                $this->escape($queueConnection),
                $this->escape($queueName),
            );
            $lines[] = sprintf('laravel_queue_jobs_failed_total{%s} %d', $labels, (int) ($values['failed'] ?? 0));
        }

        $depths = DB::table('jobs')
            ->selectRaw('queue, count(*) as aggregate')
            ->groupBy('queue')
            ->pluck('aggregate', 'queue')
            ->all();

        if ($depths === []) {
            $depths = ['default' => 0];
        }

        ksort($depths);

        $lines[] = '# HELP laravel_queue_depth Current number of pending queue jobs.';
        $lines[] = '# TYPE laravel_queue_depth gauge';

        foreach ($depths as $queueName => $depth) {
            $labels = sprintf(
                'connection="%s",queue="%s"',
                $this->escape($connection),
                $this->escape((string) $queueName),
            );
            $lines[] = sprintf('laravel_queue_depth{%s} %d', $labels, (int) $depth);
        }

        $failedJobs = (int) DB::table('failed_jobs')->count();
        $lines[] = '# HELP laravel_queue_failed_jobs Current number of failed jobs stored in the database.';
        $lines[] = '# TYPE laravel_queue_failed_jobs gauge';
        $lines[] = sprintf('laravel_queue_failed_jobs{connection="%s"} %d', $this->escape($connection), $failedJobs);

        return response(implode("\n", $lines)."\n", 200)
            ->header('Content-Type', 'text/plain; version=0.0.4; charset=utf-8');
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', "\n", '"'], ['\\\\', '\\n', '\\"'], $value);
    }
}
