<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\MetricsStore;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        FormRequest::failOnUnknownFields(true);

        Date::use(CarbonImmutable::class);

        Event::listen(JobProcessed::class, function (JobProcessed $event): void {
            $this->recordQueueJob($event->connectionName, $event->job->getQueue(), false);
        });

        Event::listen(JobFailed::class, function (JobFailed $event): void {
            $this->recordQueueJob($event->connectionName, $event->job->getQueue(), true);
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
}
