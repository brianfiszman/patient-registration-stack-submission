<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | OpenTelemetry tracing (OTLP/HTTP)
    |--------------------------------------------------------------------------
    |
    | Traces are opt-in through the environment. When OTEL_ENABLED is false or
    | no endpoint is configured the tracer records nothing and sends nothing.
    |
    */
    'enabled' => filter_var(env('OTEL_ENABLED', false), FILTER_VALIDATE_BOOL),
    'endpoint' => (string) env('OTEL_EXPORTER_OTLP_ENDPOINT', ''),
    'service_name' => (string) env('OTEL_SERVICE_NAME', 'patient-registration-backend'),
    'sample_ratio' => (float) env('OTEL_TRACES_SAMPLE_RATIO', 1.0),
    'timeout_ms' => (int) env('OTEL_EXPORT_TIMEOUT_MS', 300),
];
