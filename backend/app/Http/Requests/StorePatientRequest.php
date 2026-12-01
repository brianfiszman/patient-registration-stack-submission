<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StorePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => [
                'required',
                'string',
                'max:255',
                'regex:/^[\p{L}\s]+$/u',
            ],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                'regex:/^[^@\s]+@gmail\.com$/i',
                'unique:patients,email',
            ],
            'country_code' => [
                'required',
                'string',
                'regex:/^\+[1-9]\d{0,2}$/',
            ],
            'phone_number' => [
                'required',
                'string',
                'regex:/^\d{6,15}$/',
            ],
            'document_photo' => [
                'required',
                'file',
                'mimes:jpg',
                'extensions:jpg',
                'mimetypes:image/jpeg',
                'max:5120',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.required' => 'The full name is required.',
            'full_name.regex' => 'The full name may only contain letters and spaces.',
            'email.required' => 'The email address is required.',
            'email.email' => 'The email address must be valid.',
            'email.regex' => 'The email address must be a Gmail address.',
            'email.unique' => 'The email address is already registered.',
            'country_code.required' => 'The country code is required.',
            'country_code.regex' => 'The country code must start with + and contain 1 to 3 digits.',
            'phone_number.required' => 'The phone number is required.',
            'phone_number.regex' => 'The phone number must contain between 6 and 15 digits.',
            'document_photo.required' => 'The document photo is required.',
            'document_photo.mimes' => 'The document photo must be a JPG image.',
            'document_photo.extensions' => 'The document photo must have a .jpg extension.',
            'document_photo.mimetypes' => 'The document photo must be a valid JPEG image.',
            'document_photo.max' => 'The document photo may not be larger than 5 MB.',
        ];
    }
}
