<?php

declare(strict_types=1);

use App\Models\Patient;
use Illuminate\Support\Facades\Storage;

it('returns an empty patient list', function (): void {
    $this->getJson('/api/patients')
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('lists patients newest first with document photo URLs', function (): void {
    Storage::fake('public');

    Patient::factory()->create([
        'full_name' => 'Older Patient',
        'document_photo_path' => 'patients/older.jpg',
        'created_at' => now()->subDay(),
    ]);

    Patient::factory()->create([
        'full_name' => 'Newer Patient',
        'document_photo_path' => 'patients/newer.jpg',
    ]);

    $this->getJson('/api/patients')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.full_name', 'Newer Patient')
        ->assertJsonPath('data.1.full_name', 'Older Patient')
        ->assertJsonPath('data.0.document_photo_url', '/storage/patients/newer.jpg')
        ->assertJsonMissingPath('data.0.document_photo_path');
});
