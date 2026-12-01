<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory;

    protected $fillable = [
        'full_name',
        'email',
        'country_code',
        'phone_number',
        'document_photo_path',
    ];

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value): string => Str::lower($value));
    }
}
