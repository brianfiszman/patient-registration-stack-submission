import { describe, expect, it } from 'vitest'
import type { PatientFormValues } from '../types/patient'
import { MAX_PHOTO_SIZE, validatePatient } from './validation'

function validValues(): PatientFormValues {
  return {
    full_name: 'Ada Lovelace',
    email: 'ada@gmail.com',
    country_code: '+598',
    phone_number: '99123456',
    document_photo: new File(['jpeg'], 'document.jpg', { type: 'image/jpeg' }),
  }
}

describe('validatePatient', () => {
  it('accepts valid patient data', () => {
    expect(validatePatient(validValues())).toEqual({})
  })

  it('requires all fields', () => {
    expect(
      validatePatient({
        full_name: '',
        email: '',
        country_code: '',
        phone_number: '',
        document_photo: null,
      }),
    ).toEqual({
      full_name: 'The full name is required.',
      email: 'The email address is required.',
      country_code: 'The country code is required.',
      phone_number: 'The phone number is required.',
      document_photo: 'The document photo is required.',
    })
  })

  it('rejects numbers in the full name', () => {
    expect(validatePatient({ ...validValues(), full_name: 'Ada 123' })).toHaveProperty(
      'full_name',
      'The full name may only contain letters and spaces.',
    )
  })

  it('rejects non-Gmail email addresses', () => {
    expect(validatePatient({ ...validValues(), email: 'ada@example.com' })).toHaveProperty(
      'email',
      'Enter a valid @gmail.com address.',
    )
  })

  it('rejects invalid country codes and phone numbers', () => {
    expect(validatePatient({ ...validValues(), country_code: '598' })).toHaveProperty(
      'country_code',
    )
    expect(validatePatient({ ...validValues(), phone_number: '12-345' })).toHaveProperty(
      'phone_number',
    )
  })

  it('rejects non-JPG files', () => {
    expect(
      validatePatient({
        ...validValues(),
        document_photo: new File(['png'], 'document.png', { type: 'image/png' }),
      }),
    ).toHaveProperty('document_photo', 'Only .jpg images are accepted.')
  })

  it('rejects files larger than 5 MB', () => {
    const file = new File(['jpeg'], 'document.jpg', { type: 'image/jpeg' })
    Object.defineProperty(file, 'size', { value: MAX_PHOTO_SIZE + 1 })

    expect(validatePatient({ ...validValues(), document_photo: file })).toHaveProperty(
      'document_photo',
      'The image must be smaller than 5 MB.',
    )
  })
})
