import type { PatientFieldErrors, PatientFormValues } from '../types/patient'

export const MAX_PHOTO_SIZE = 5 * 1024 * 1024

export function validatePatient(values: PatientFormValues): PatientFieldErrors {
  const errors: PatientFieldErrors = {}
  const fullName = values.full_name.trim()
  const email = values.email.trim()
  const countryCode = values.country_code.trim()
  const phoneNumber = values.phone_number.trim()
  const photo = values.document_photo

  if (!fullName) {
    errors.full_name = 'The full name is required.'
  } else if (!/^[\p{L}\s]+$/u.test(fullName)) {
    errors.full_name = 'The full name may only contain letters and spaces.'
  }

  if (!email) {
    errors.email = 'The email address is required.'
  } else if (!/^[^@\s]+@gmail\.com$/i.test(email)) {
    errors.email = 'Enter a valid @gmail.com address.'
  }

  if (!countryCode) {
    errors.country_code = 'The country code is required.'
  } else if (!/^\+[1-9]\d{0,2}$/.test(countryCode)) {
    errors.country_code = 'Use a code such as +598.'
  }

  if (!phoneNumber) {
    errors.phone_number = 'The phone number is required.'
  } else if (!/^\d{6,15}$/.test(phoneNumber)) {
    errors.phone_number = 'Use between 6 and 15 digits.'
  }

  if (!photo) {
    errors.document_photo = 'The document photo is required.'
  } else if (!photo.name.toLowerCase().endsWith('.jpg')) {
    errors.document_photo = 'Only .jpg images are accepted.'
  } else if (photo.type !== 'image/jpeg') {
    errors.document_photo = 'The selected file is not a valid JPEG image.'
  } else if (photo.size > MAX_PHOTO_SIZE) {
    errors.document_photo = 'The image must be smaller than 5 MB.'
  }

  return errors
}
