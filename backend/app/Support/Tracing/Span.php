<?php

declare(strict_types=1);

namespace App\Support\Tracing;

/**
 * A single OpenTelemetry span produced by the lightweight in-process tracer.
 */
final class Span
{
    public const KIND_INTERNAL = 1;

    public const KIND_SERVER = 2;

    public const KIND_CLIENT = 3;

    public const KIND_PRODUCER = 4;

    public const KIND_CONSUMER = 5;

    public const STATUS_UNSET = 0;

    public const STATUS_OK = 1;

    public const STATUS_ERROR = 2;

    /** @var array<string, string|int|float|bool> */
    private array $attributes = [];

    private int $endTimeUnixNano = 0;

    private int $statusCode = self::STATUS_UNSET;

    private string $statusMessage = '';

    public function __construct(
        public readonly string $traceId,
        public readonly string $spanId,
        public readonly ?string $parentSpanId,
        public readonly string $name,
        public readonly int $kind,
        public readonly int $startTimeUnixNano,
    ) {}

    public function setAttribute(string $key, string|int|float|bool $value): self
    {
        $this->attributes[$key] = $value;

        return $this;
    }

    /**
     * @param  array<string, string|int|float|bool>  $attributes
     */
    public function setAttributes(array $attributes): self
    {
        foreach ($attributes as $key => $value) {
            $this->attributes[$key] = $value;
        }

        return $this;
    }

    public function setStatus(int $code, string $message = ''): self
    {
        $this->statusCode = $code;
        $this->statusMessage = $message;

        return $this;
    }

    public function end(): void
    {
        if ($this->endTimeUnixNano === 0) {
            $this->endTimeUnixNano = Tracer::nowUnixNano();
        }
    }

    public function isEnded(): bool
    {
        return $this->endTimeUnixNano !== 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toOtlp(): array
    {
        $span = [
            'traceId' => $this->traceId,
            'spanId' => $this->spanId,
            'name' => $this->name,
            'kind' => $this->kind,
            'startTimeUnixNano' => (string) $this->startTimeUnixNano,
            'endTimeUnixNano' => (string) ($this->endTimeUnixNano ?: $this->startTimeUnixNano),
            'attributes' => self::encodeAttributes($this->attributes),
        ];

        if ($this->parentSpanId !== null && $this->parentSpanId !== '') {
            $span['parentSpanId'] = $this->parentSpanId;
        }

        if ($this->statusCode !== self::STATUS_UNSET) {
            $span['status'] = ['code' => $this->statusCode];

            if ($this->statusMessage !== '') {
                $span['status']['message'] = $this->statusMessage;
            }
        }

        return $span;
    }

    /**
     * @param  array<string, string|int|float|bool>  $attributes
     * @return list<array{key: string, value: array<string, string|bool>}>
     */
    public static function encodeAttributes(array $attributes): array
    {
        $encoded = [];

        foreach ($attributes as $key => $value) {
            if (is_bool($value)) {
                $encoded[] = ['key' => $key, 'value' => ['boolValue' => $value]];
            } elseif (is_int($value)) {
                $encoded[] = ['key' => $key, 'value' => ['intValue' => (string) $value]];
            } elseif (is_float($value)) {
                $encoded[] = ['key' => $key, 'value' => ['doubleValue' => $value]];
            } else {
                $encoded[] = ['key' => $key, 'value' => ['stringValue' => $value]];
            }
        }

        return $encoded;
    }
}
