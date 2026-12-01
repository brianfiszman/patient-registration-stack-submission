<?php

declare(strict_types=1);

use App\Mail\PatientConfirmation;
use App\Models\Patient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('registers a patient with a JPG document photo', function (): void {
    Storage::fake('public');

    $response = $this->post('/api/patients', patientPayload(), [
        'Accept' => 'application/json',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.full_name', 'Ada Lovelace')
        ->assertJsonPath('data.email', 'ada@gmail.com')
        ->assertJsonPath('data.country_code', '+598')
        ->assertJsonPath('data.phone_number', '99123456');

    $photoUrl = $response->json('data.document_photo_url');

    expect($photoUrl)->toStartWith('/storage/patients/');

    Storage::disk('public')->assertExists(Str::after($photoUrl, '/storage/'));

    $this->assertDatabaseHas('patients', [
        'full_name' => 'Ada Lovelace',
        'email' => 'ada@gmail.com',
        'country_code' => '+598',
        'phone_number' => '99123456',
    ]);
});

it('queues a patient confirmation email', function (): void {
    Mail::fake();
    Storage::fake('public');

    $this->post('/api/patients', patientPayload(), [
        'Accept' => 'application/json',
    ])->assertCreated();

    Mail::assertQueued(PatientConfirmation::class, fn (PatientConfirmation $mail): bool => $mail->hasTo('ada@gmail.com'));
    Mail::assertNothingSent();
});

it('requires every patient field', function (): void {
    $this->postJson('/api/patients', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'full_name',
            'email',
            'country_code',
            'phone_number',
            'document_photo',
        ]);
});

it('rejects a full name containing numbers', function (): void {
    $this->post('/api/patients', patientPayload([
        'full_name' => 'Ada 123',
    ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('full_name');
});

it('rejects email addresses outside gmail', function (): void {
    $this->post('/api/patients', patientPayload([
        'email' => 'ada@example.com',
    ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('rejects duplicate email addresses', function (): void {
    Patient::factory()->create(['email' => 'ada@gmail.com']);

    $this->post('/api/patients', patientPayload(), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('normalizes the email address to lowercase', function (): void {
    Storage::fake('public');

    $this->post('/api/patients', patientPayload([
        'email' => 'ADA@GMAIL.COM',
    ]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'ada@gmail.com');

    $this->assertDatabaseHas('patients', ['email' => 'ada@gmail.com']);
});

it('rejects an invalid country code', function (): void {
    $this->post('/api/patients', patientPayload([
        'country_code' => '598',
    ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('country_code');
});

it('rejects an invalid phone number', function (): void {
    $this->post('/api/patients', patientPayload([
        'phone_number' => '12-345',
    ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone_number');
});

it('rejects a document photo that is not a JPG', function (): void {
    $this->post('/api/patients', patientPayload([
        'document_photo' => UploadedFile::fake()->create('document.png', 10, 'image/png'),
    ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('document_photo');
});

it('rejects unknown patient fields', function (): void {
    $this->post('/api/patients', patientPayload([
        'unexpected' => true,
    ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('unexpected');
});
