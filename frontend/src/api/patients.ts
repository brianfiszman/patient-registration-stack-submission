import type { Patient, PatientFormValues } from '../types/patient'

const API_BASE_URL = (import.meta.env.VITE_API_URL ?? 'http://localhost:8000').replace(/\/$/, '')

export class ApiError extends Error {
  readonly status: number
  readonly fieldErrors: Record<string, string[]>

  constructor(message: string, status: number, fieldErrors: Record<string, string[]> = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.fieldErrors = fieldErrors
  }
}

async function readResponse<T>(response: Response): Promise<T> {
  const payload = await response.json().catch(() => null)

  if (!response.ok) {
    const message = payload?.message ?? 'The request could not be completed.'
    const fieldErrors = payload?.errors ?? {}

    throw new ApiError(message, response.status, fieldErrors)
  }

  return payload as T
}

export async function listPatients(signal?: AbortSignal): Promise<Patient[]> {
  const response = await fetch(`${API_BASE_URL}/api/patients`, {
    headers: { Accept: 'application/json' },
    signal,
  })

  const payload = await readResponse<{ data: Patient[] }>(response)

  return payload.data
}

export async function createPatient(values: PatientFormValues): Promise<Patient> {
  if (!values.document_photo) {
    throw new Error('The document photo is required.')
  }

  const body = new FormData()
  body.append('full_name', values.full_name.trim())
  body.append('email', values.email.trim())
  body.append('country_code', values.country_code.trim())
  body.append('phone_number', values.phone_number.trim())
  body.append('document_photo', values.document_photo)

  const response = await fetch(`${API_BASE_URL}/api/patients`, {
    method: 'POST',
    headers: { Accept: 'application/json' },
    body,
  })

  const payload = await readResponse<{ data: Patient }>(response)

  return payload.data
}
