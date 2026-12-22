<?php

declare(strict_types=1);

namespace App\Support\Tracing;

/**
 * Minimal in-process OpenTelemetry tracer that exports spans to an OTLP/HTTP
 * collector as JSON, without adding a Composer dependency.
 *
 * Spans are buffered per request or queue job and flushed in one HTTP call.
 * Export failures are ignored and bounded by a short timeout so an unavailable
 * collector can never break the application.
 */
final class Tracer
{
    private const MAX_BUFFERED_SPANS = 500;

    /** @var list<Span> */
    private array $active = [];

    /** @var list<Span> */
    private array $finished = [];

    public function __construct(
        private readonly bool $enabled,
        private readonly string $endpoint,
        private readonly string $serviceName,
        private readonly float $sampleRatio = 1.0,
        private readonly int $timeoutMs = 300,
    ) {}

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function serviceName(): string
    {
        return $this->serviceName;
    }

    /**
     * @param  array<string, string|int|float|bool>  $attributes
     */
    public function startSpan(
        string $name,
        int $kind = Span::KIND_INTERNAL,
        array $attributes = [],
        ?string $traceparent = null,
    ): ?Span {
        if (! $this->enabled) {
            return null;
        }

        $parent = self::parseTraceparent($traceparent);
        $current = $this->current();

        if ($parent === null && $current === null && ! $this->shouldSample()) {
            return null;
        }

        $traceId = $parent['trace_id'] ?? $current?->traceId ?? bin2hex(random_bytes(16));
        $parentSpanId = $parent['span_id'] ?? $current?->spanId;

        $span = new Span(
            traceId: $traceId,
            spanId: bin2hex(random_bytes(8)),
            parentSpanId: $parentSpanId,
            name: $name,
            kind: $kind,
            startTimeUnixNano: self::nowUnixNano(),
        );

        if ($attributes !== []) {
            $span->setAttributes($attributes);
        }

        $this->active[] = $span;

        return $span;
    }

    public function endSpan(?Span $span): void
    {
        if ($span === null) {
            return;
        }

        $span->end();

        for ($index = count($this->active) - 1; $index >= 0; $index--) {
            if ($this->active[$index] === $span) {
                array_splice($this->active, $index, 1);
                break;
            }
        }

        if (count($this->finished) < self::MAX_BUFFERED_SPANS) {
            $this->finished[] = $span;
        }
    }

    public function current(): ?Span
    {
        $count = count($this->active);

        return $count > 0 ? $this->active[$count - 1] : null;
    }

    /**
     * W3C traceparent header for the currently active span, if any.
     */
    public function traceparent(): ?string
    {
        $current = $this->current();

        if ($current === null) {
            return null;
        }

        return '00-'.$current->traceId.'-'.$current->spanId.'-01';
    }

    public function flush(): void
    {
        if ($this->finished === []) {
            return;
        }

        $spans = $this->finished;
        $this->finished = [];

        if (! $this->enabled || $this->endpoint === '') {
            return;
        }

        $this->export($spans);
    }

    /**
     * @return array{trace_id: string, span_id: string, sampled: bool}|null
     */
    public static function parseTraceparent(?string $traceparent): ?array
    {
        if ($traceparent === null) {
            return null;
        }

        $parts = explode('-', trim($traceparent));

        if (count($parts) !== 4) {
            return null;
        }

        [$version, $traceId, $spanId, $flags] = $parts;

        if ($version !== '00'
            || preg_match('/^[0-9a-f]{32}$/', $traceId) !== 1
            || $traceId === str_repeat('0', 32)
            || preg_match('/^[0-9a-f]{16}$/', $spanId) !== 1
            || $spanId === str_repeat('0', 16)
            || preg_match('/^[0-9a-f]{2}$/', $flags) !== 1) {
            return null;
        }

        return [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'sampled' => ((int) hexdec($flags) & 1) === 1,
        ];
    }

    public static function nowUnixNano(): int
    {
        [$fraction, $seconds] = explode(' ', microtime());

        return ((int) $seconds) * 1_000_000_000 + (int) round(((float) $fraction) * 1_000_000_000);
    }

    private function shouldSample(): bool
    {
        if ($this->sampleRatio >= 1.0) {
            return true;
        }

        if ($this->sampleRatio <= 0.0) {
            return false;
        }

        return random_int(1, 10_000) <= (int) round($this->sampleRatio * 10_000);
    }

    /**
     * @param  list<Span>  $spans
     */
    private function export(array $spans): void
    {
        $payload = [
            'resourceSpans' => [[
                'resource' => [
                    'attributes' => Span::encodeAttributes([
                        'service.name' => $this->serviceName,
                        'service.namespace' => 'patient-registration',
                        'telemetry.sdk.name' => 'patient-registration-manual',
                        'telemetry.sdk.language' => 'php',
                        'telemetry.sdk.version' => '1.0.0',
                    ]),
                ],
                'scopeSpans' => [[
                    'scope' => ['name' => 'patient-registration', 'version' => '1.0.0'],
                    'spans' => array_map(static fn (Span $span): array => $span->toOtlp(), $spans),
                ]],
            ]],
        ];

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);

        if (! is_string($json)) {
            return;
        }

        $url = rtrim($this->endpoint, '/').'/v1/traces';

        if (function_exists('curl_init')) {
            $handle = curl_init($url);

            if ($handle === false) {
                return;
            }

            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT_MS => $this->timeoutMs,
                CURLOPT_CONNECTTIMEOUT_MS => min(100, $this->timeoutMs),
            ]);

            @curl_exec($handle);
            curl_close($handle);

            return;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => $json,
                'timeout' => max(0.1, $this->timeoutMs / 1000),
                'ignore_errors' => true,
            ],
        ]);

        @file_get_contents($url, false, $context);
    }
}
