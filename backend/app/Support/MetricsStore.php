<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Small file-backed Prometheus metrics store shared by the PHP-FPM/CLI server
 * process and the queue worker through Laravel's storage PVC.
 *
 * A file store avoids adding a database table or an external dependency for the
 * development metrics endpoint. All updates take an exclusive flock so the
 * backend and worker can write concurrently.
 */
final class MetricsStore
{
    private string $path;

    public function __construct()
    {
        $directory = storage_path('framework/metrics');

        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $this->path = $directory.'/metrics.json';
    }

    public function observeHttp(string $method, string $route, int $status, float $durationSeconds): void
    {
        $this->mutate(static function (array &$data) use ($method, $route, $status, $durationSeconds): void {
            $key = $method.'|'.$route.'|'.$status;

            if (! isset($data['http'][$key])) {
                $data['http'][$key] = ['count' => 0, 'duration' => 0.0];
            }

            $data['http'][$key]['count']++;
            $data['http'][$key]['duration'] += $durationSeconds;
        });
    }

    public function recordQueueJob(string $connection, string $queue, bool $failed): void
    {
        $this->mutate(static function (array &$data) use ($connection, $queue, $failed): void {
            $key = $connection.'|'.$queue;

            if (! isset($data['queue'][$key])) {
                $data['queue'][$key] = ['processed' => 0, 'failed' => 0];
            }

            $data['queue'][$key][$failed ? 'failed' : 'processed']++;
        });
    }

    /**
     * @return array{http: array<string, array{count: int, duration: float}>, queue: array<string, array{processed: int, failed: int}>}
     */
    public function snapshot(): array
    {
        $empty = ['http' => [], 'queue' => []];

        if (! is_file($this->path)) {
            return $empty;
        }

        $handle = @fopen($this->path, 'r');

        if ($handle === false) {
            return $empty;
        }

        try {
            if (! flock($handle, LOCK_SH)) {
                return $empty;
            }

            try {
                $raw = stream_get_contents($handle);
            } finally {
                flock($handle, LOCK_UN);
            }
        } finally {
            fclose($handle);
        }

        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        if (! is_array($decoded)) {
            return $empty;
        }

        return [
            'http' => is_array($decoded['http'] ?? null) ? $decoded['http'] : [],
            'queue' => is_array($decoded['queue'] ?? null) ? $decoded['queue'] : [],
        ];
    }

    /**
     * @param  callable(array<string, mixed>&): void  $callback
     */
    private function mutate(callable $callback): void
    {
        $handle = @fopen($this->path, 'c+');

        if ($handle === false) {
            return;
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return;
            }

            try {
                $raw = stream_get_contents($handle);
                $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

                if (! is_array($data)) {
                    $data = ['http' => [], 'queue' => []];
                }

                if (! is_array($data['http'] ?? null)) {
                    $data['http'] = [];
                }

                if (! is_array($data['queue'] ?? null)) {
                    $data['queue'] = [];
                }

                $callback($data);

                $encoded = json_encode($data, JSON_THROW_ON_ERROR);
                rewind($handle);
                ftruncate($handle, 0);
                fwrite($handle, $encoded);
                fflush($handle);
            } finally {
                flock($handle, LOCK_UN);
            }
        } finally {
            fclose($handle);
        }
    }
}
