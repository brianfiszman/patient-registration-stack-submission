<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Monolog\Formatter\JsonFormatter;
use RuntimeException;

/**
 * Capture JSON lines written by the configured stderr channel in a temporary
 * file instead of the real process stderr.
 *
 * @return list<array<string, mixed>>
 */
function captureStructuredLogs(Closure $callback): array
{
    $path = tempnam(sys_get_temp_dir(), 'patient-logs-');
    $originalDefault = config('logging.default');
    $originalStream = config('logging.channels.stderr.handler_with.stream');

    config([
        'logging.default' => 'stderr',
        'logging.channels.stderr.handler_with.stream' => $path,
    ]);

    Log::forgetChannel('stderr');

    try {
        $callback();
        Log::forgetChannel('stderr');

        $raw = file_get_contents($path);
        $lines = $raw === false ? [] : preg_split('/\R/', trim($raw));
        $lines = array_values(array_filter($lines ?: [], static fn (string $line): bool => $line !== ''));

        return array_map(static function (string $line): array {
            $decoded = json_decode($line, true);

            if (! is_array($decoded)) {
                throw new RuntimeException('Invalid JSON log line: '.$line);
            }

            return $decoded;
        }, $lines);
    } finally {
        Log::forgetChannel('stderr');
        Context::flush();
        config([
            'logging.default' => $originalDefault,
            'logging.channels.stderr.handler_with.stream' => $originalStream,
        ]);
        @unlink($path);
    }
}

final class LoggingFailingJob implements ShouldQueue
{
    public function handle(): void
    {
        throw new RuntimeException('simulated queue failure');
    }
}

it('configures the stderr channel with single-line JSON and Context fields', function (): void {
    expect(config('logging.channels.stderr.formatter'))->toBe(JsonFormatter::class)
        ->and(config('logging.channels.stderr.handler_with.stream'))->toBe('php://stderr')
        ->and(config('logging.channels.stderr.formatter_with.includeStacktraces'))->toBeTrue();

    $records = captureStructuredLogs(function (): void {
        Context::add([
            'trace_id' => 'trace-abc',
            'span_id' => 'span-123',
        ]);

        Log::info('structured.test', ['answer' => 42]);
        Log::warning('structured.second');
    });

    expect($records)->toHaveCount(2);
    expect($records[0]['message'])->toBe('structured.test')
        ->and($records[0]['level_name'])->toBe('INFO');

    expect($records[0]['context'])->toMatchArray(['answer' => 42]);
    expect($records[0]['extra'])->toMatchArray([
        'trace_id' => 'trace-abc',
        'span_id' => 'span-123',
    ]);
    expect($records[1]['message'])->toBe('structured.second');
});

it('keeps exception stack traces inline on a single JSON line', function (): void {
    $records = captureStructuredLogs(function (): void {
        Log::error('boom', [
            'exception' => new RuntimeException("first line\nsecond line"),
        ]);
    });

    expect($records)->toHaveCount(1);

    $exception = $records[0]['context']['exception'] ?? null;

    expect($exception)->toBeArray()
        ->and($exception['class'])->toBe(RuntimeException::class)
        ->and($exception['message'])->toBe("first line\nsecond line")
        ->and($exception['trace'])->toBeArray()->not->toBeEmpty();
});

it('logs structured access lines with request id, trace id and no query string', function (): void {
    $records = captureStructuredLogs(function (): void {
        Context::add([
            'trace_id' => 'trace-access-1',
            'span_id' => 'span-access-1',
        ]);

        $response = $this->withHeaders([
            'X-Request-Id' => 'req-123-abc',
            'Accept' => 'application/json',
        ])->getJson('/api/patients?email=ada@gmail.com');

        expect($response->status())->toBe(200)
            ->and($response->headers->get('X-Request-Id'))->toBe('req-123-abc');
    });

    $access = collect($records)->firstWhere('message', 'http.request');

    expect($access)->not->toBeNull()
        ->and($access['context']['request_id'])->toBe('req-123-abc')
        ->and($access['context']['method'])->toBe('GET')
        ->and($access['context']['path'])->toBe('/api/patients')
        ->and($access['context']['route'])->toBe('api/patients')
        ->and($access['context']['status'])->toBe(200)
        ->and($access['context']['duration_ms'])->toBeNumeric()
        ->and($access['context']['trace_id'])->toBe('trace-access-1');

    expect(json_encode($access))->not->toContain('ada@gmail.com');
});

it('generates a safe X-Request-Id when the incoming header is invalid', function (): void {
    $generated = null;

    $records = captureStructuredLogs(function () use (&$generated): void {
        $response = $this->withHeaders([
            'X-Request-Id' => 'invalid id with spaces',
            'Accept' => 'application/json',
        ])->getJson('/api/patients');

        $generated = $response->headers->get('X-Request-Id');
    });

    $access = collect($records)->firstWhere('message', 'http.request');

    expect($generated)->toBeString()->toMatch('/^[a-f0-9]{32}$/')
        ->and($access['context']['request_id'])->toBe($generated);
});

it('excludes probe and metrics endpoints from access logs', function (): void {
    $records = captureStructuredLogs(function (): void {
        $this->get('/up')->assertOk();
        $this->get('/health')->assertNotFound();
        $this->get('/metrics')->assertOk();
        $this->getJson('/api/patients')->assertOk();
    });

    $access = collect($records)->where('message', 'http.request')->values();

    expect($access)->toHaveCount(1)
        ->and($access[0]['context']['path'])->toBe('/api/patients');
});

it('logs one access line for validation errors', function (): void {
    $records = captureStructuredLogs(function (): void {
        $response = $this->withHeaders([
            'X-Request-Id' => 'req-validation-1',
            'Accept' => 'application/json',
        ])->postJson('/api/patients', []);

        $response->assertUnprocessable()
            ->assertHeader('X-Request-Id', 'req-validation-1');
    });

    $access = collect($records)->where('message', 'http.request')->values();

    expect($access)->toHaveCount(1)
        ->and($access[0]['context']['status'])->toBe(422)
        ->and($access[0]['context']['request_id'])->toBe('req-validation-1')
        ->and($access[0]['level_name'])->toBe('INFO');
});

it('logs one access line and sets the header for server errors', function (): void {
    Route::get('/_logging/error', static fn () => throw new RuntimeException('server error'));

    $records = captureStructuredLogs(function (): void {
        $response = $this->withHeaders(['X-Request-Id' => 'req-error-1'])
            ->get('/_logging/error');

        $response->assertStatus(500)
            ->assertHeader('X-Request-Id', 'req-error-1');
    });

    $access = collect($records)->where('message', 'http.request')->values();

    expect($access)->toHaveCount(1)
        ->and($access[0]['context']['status'])->toBe(500)
        ->and($access[0]['context']['request_id'])->toBe('req-error-1')
        ->and($access[0]['context']['path'])->toBe('/_logging/error');
});

it('logs queue lifecycle and patient.registered with inherited context and no PII', function (): void {
    Storage::fake('public');
    config([
        'queue.default' => 'sync',
        'mail.default' => 'array',
    ]);
    $patientId = null;

    $records = captureStructuredLogs(function () use (&$patientId): void {
        Context::add([
            'trace_id' => 'trace-queue-1',
            'span_id' => 'span-queue-1',
        ]);

        $response = $this->withHeaders([
            'X-Request-Id' => 'req-queue-1',
            'Accept' => 'application/json',
        ])->post('/api/patients', patientPayload());

        $response->assertCreated();
        $patientId = $response->json('data.id');
    });

    $domain = collect($records)->firstWhere('message', 'patient.registered');
    $processing = collect($records)->firstWhere('message', 'queue.job.processing');
    $queue = collect($records)->firstWhere('message', 'queue.job.processed');

    expect($domain)->not->toBeNull()
        ->and($domain['context'])->toBe(['patient_id' => $patientId]);

    expect($processing)->not->toBeNull()
        ->and($processing['context']['job'])->toContain('PatientConfirmation')
        ->and($processing['context']['queue'])->toBe('sync')
        ->and($processing['context']['attempt'])->toBe(1)
        ->and($processing['context']['duration_ms'])->toBe(0.0)
        ->and($processing['context']['status'])->toBe('processing')
        ->and($processing['context']['request_id'])->toBe('req-queue-1')
        ->and($processing['context']['trace_id'])->toBe('trace-queue-1');

    expect($queue)->not->toBeNull()
        ->and($queue['context']['job'])->toContain('PatientConfirmation')
        ->and($queue['context']['queue'])->toBe('sync')
        ->and($queue['context']['attempt'])->toBe(1)
        ->and($queue['context']['duration_ms'])->toBeNumeric()
        ->and($queue['context']['status'])->toBe('processed')
        ->and($queue['context']['request_id'])->toBe('req-queue-1')
        ->and($queue['context']['trace_id'])->toBe('trace-queue-1');

    $encoded = json_encode($records);

    expect($encoded)
        ->not->toContain('Ada Lovelace')
        ->not->toContain('ada@gmail.com')
        ->not->toContain('+598')
        ->not->toContain('99123456')
        ->not->toContain('document_photo');
});

it('propagates request and trace context into queued job payloads', function (): void {
    Storage::fake('public');
    config(['queue.default' => 'database']);

    captureStructuredLogs(function (): void {
        Context::add([
            'trace_id' => 'trace-payload-1',
            'span_id' => 'span-payload-1',
        ]);

        $this->withHeaders([
            'X-Request-Id' => 'req-payload-1',
            'Accept' => 'application/json',
        ])->post('/api/patients', patientPayload())->assertCreated();
    });

    $row = DB::table('jobs')->first();
    expect($row)->not->toBeNull();

    $payload = json_decode((string) $row->payload, true);
    $context = $payload['illuminate:log:context'] ?? null;

    expect($context)->toBeArray();

    $data = array_map(static fn (string $value): mixed => unserialize($value), $context['data']);

    expect($data['request_id'])->toBe('req-payload-1')
        ->and($data['trace_id'])->toBe('trace-payload-1')
        ->and($data['span_id'])->toBe('span-payload-1');
});

it('logs failed queue jobs with status, exception class and inherited context', function (): void {
    config(['queue.default' => 'sync']);

    $records = captureStructuredLogs(function (): void {
        Context::add([
            'trace_id' => 'trace-fail-1',
            'span_id' => 'span-fail-1',
            'request_id' => 'req-fail-1',
        ]);

        try {
            dispatch(new LoggingFailingJob);
        } catch (RuntimeException $exception) {
            expect($exception->getMessage())->toBe('simulated queue failure');
        }
    });

    $failed = collect($records)->firstWhere('message', 'queue.job.failed');

    expect($failed)->not->toBeNull()
        ->and($failed['level_name'])->toBe('ERROR')
        ->and($failed['context']['job'])->toBe(LoggingFailingJob::class)
        ->and($failed['context']['queue'])->toBe('sync')
        ->and($failed['context']['attempt'])->toBe(1)
        ->and($failed['context']['duration_ms'])->toBeNumeric()
        ->and($failed['context']['status'])->toBe('failed')
        ->and($failed['context']['exception'])->toBe(RuntimeException::class)
        ->and($failed['context']['exception_trace'])->toBeArray()->not->toBeEmpty()
        ->and($failed['context']['request_id'])->toBe('req-fail-1')
        ->and($failed['context']['trace_id'])->toBe('trace-fail-1')
        ->and(json_encode($failed))->not->toContain('simulated queue failure');
});
