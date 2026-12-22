<?php

declare(strict_types=1);

namespace App\Actions\Patients;

use App\Mail\PatientConfirmation;
use App\Models\Patient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class RegisterPatient
{
    public function __invoke(array $data, UploadedFile $documentPhoto): Patient
    {
        $photoPath = $documentPhoto->store('patients', 'public');

        if ($photoPath === false) {
            throw new RuntimeException('The document photo could not be stored.');
        }

        try {
            $patient = Patient::create([
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'country_code' => $data['country_code'],
                'phone_number' => $data['phone_number'],
                'document_photo_path' => $photoPath,
            ]);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($photoPath);

            throw $exception;
        }

        Log::info('patient.registered', [
            'patient_id' => (int) $patient->getKey(),
        ]);

        Mail::to($patient->email)->queue(new PatientConfirmation($patient));

        return $patient;
    }
}
