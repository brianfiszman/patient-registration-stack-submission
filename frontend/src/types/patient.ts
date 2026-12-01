export interface Patient {
  id: number
  full_name: string
  email: string
  country_code: string
  phone_number: string
  document_photo_url: string
}

export interface PatientFormValues {
  full_name: string
  email: string
  country_code: string
  phone_number: string
  document_photo: File | null
}

export type PatientField = keyof PatientFormValues
export type PatientFieldErrors = Partial<Record<PatientField, string>>
