<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // Tests inject deterministic trace context; never let the ambient
        // environment enable the tracer while the application boots.
        $_ENV['OTEL_ENABLED'] = 'false';
        $_SERVER['OTEL_ENABLED'] = 'false';
        putenv('OTEL_ENABLED=false');

        parent::setUp();

        Http::preventStrayRequests();
    }
}
