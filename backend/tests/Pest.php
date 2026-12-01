<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

pest()->use(RefreshDatabase::class)->in('Feature');

function patientPayload(array $overrides = []): array
{
    return array_replace([
        'full_name' => 'Ada Lovelace',
        'email' => 'ada@gmail.com',
        'country_code' => '+598',
        'phone_number' => '99123456',
        'document_photo' => new UploadedFile(
            base_path('tests/Fixtures/document.jpg'),
            'document.jpg',
            'image/jpeg',
            null,
            true,
        ),
    ], $overrides);
}
