import { useState, type FormEvent } from 'react'
import { ApiError } from '../api/patients'
import type { Patient, PatientField, PatientFieldErrors, PatientFormValues } from '../types/patient'
import { validatePatient } from '../utils/validation'
import { Dropzone } from './Dropzone'
import styles from './PatientForm.module.css'

interface PatientFormProps {
  onSubmit: (values: PatientFormValues) => Promise<Patient>
  onSuccess: (patient: Patient) => void
  onError: (message: string) => void
}

const initialValues: PatientFormValues = {
  full_name: '',
  email: '',
  country_code: '+598',
  phone_number: '',
  document_photo: null,
}

function FieldError({ id, message }: { id: string; message?: string }) {
  if (!message) {
    return null
  }

  return (
    <span id={id} className={styles.error} role="alert">
      {message}
    </span>
  )
}

export function PatientForm({ onSubmit, onSuccess, onError }: PatientFormProps) {
  const [values, setValues] = useState<PatientFormValues>(initialValues)
  const [errors, setErrors] = useState<PatientFieldErrors>({})
  const [submitted, setSubmitted] = useState(false)
  const [isSubmitting, setIsSubmitting] = useState(false)

  function updateField<Field extends PatientField>(field: Field, value: PatientFormValues[Field]) {
    const nextValues = { ...values, [field]: value }
    setValues(nextValues)

    if (submitted) {
      setErrors(validatePatient(nextValues))
    }
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSubmitted(true)

    const nextErrors = validatePatient(values)
    setErrors(nextErrors)

    if (Object.keys(nextErrors).length > 0) {
      return
    }

    setIsSubmitting(true)

    try {
      const patient = await onSubmit(values)
      setValues(initialValues)
      setErrors({})
      setSubmitted(false)
      onSuccess(patient)
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.fieldErrors).length > 0) {
        const serverErrors: PatientFieldErrors = {}

        for (const field of Object.keys(initialValues) as PatientField[]) {
          const message = error.fieldErrors[field]?.[0]
          if (message) {
            serverErrors[field] = message
          }
        }

        setErrors(serverErrors)
        return
      }

      onError(error instanceof Error ? error.message : 'The patient could not be registered.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <form className={styles.form} onSubmit={handleSubmit} noValidate>
      <div className={styles.heading}>
        <p className={styles.eyebrow}>New registration</p>
        <h2 id="patient-form-title">Add patient</h2>
        <p>Complete the patient information and upload a JPG document photo.</p>
      </div>

      <div className={styles.field}>
        <label htmlFor="full_name">Full name</label>
        <input
          id="full_name"
          name="full_name"
          autoComplete="name"
          value={values.full_name}
          onChange={(event) => updateField('full_name', event.target.value)}
          aria-invalid={Boolean(errors.full_name)}
          aria-describedby={errors.full_name ? 'full_name-error' : undefined}
          disabled={isSubmitting}
        />
        <FieldError id="full_name-error" message={errors.full_name} />
      </div>

      <div className={styles.field}>
        <label htmlFor="email">Email address</label>
        <input
          id="email"
          name="email"
          type="email"
          autoComplete="email"
          placeholder="name@gmail.com"
          value={values.email}
          onChange={(event) => updateField('email', event.target.value)}
          aria-invalid={Boolean(errors.email)}
          aria-describedby={errors.email ? 'email-error' : undefined}
          disabled={isSubmitting}
        />
        <FieldError id="email-error" message={errors.email} />
      </div>

      <div className={styles.phoneRow}>
        <div className={styles.field}>
          <label htmlFor="country_code">Country code</label>
          <input
            id="country_code"
            name="country_code"
            type="tel"
            inputMode="tel"
            placeholder="+598"
            value={values.country_code}
            onChange={(event) => updateField('country_code', event.target.value)}
            aria-invalid={Boolean(errors.country_code)}
            aria-describedby={errors.country_code ? 'country_code-error' : undefined}
            disabled={isSubmitting}
          />
          <FieldError id="country_code-error" message={errors.country_code} />
        </div>

        <div className={styles.field}>
          <label htmlFor="phone_number">Phone number</label>
          <input
            id="phone_number"
            name="phone_number"
            type="tel"
            inputMode="tel"
            placeholder="99123456"
            value={values.phone_number}
            onChange={(event) => updateField('phone_number', event.target.value)}
            aria-invalid={Boolean(errors.phone_number)}
            aria-describedby={errors.phone_number ? 'phone_number-error' : undefined}
            disabled={isSubmitting}
          />
          <FieldError id="phone_number-error" message={errors.phone_number} />
        </div>
      </div>

      <div className={styles.field}>
        <label htmlFor="document_photo" className={styles.label}>
          Document photo
        </label>
        <Dropzone
          file={values.document_photo}
          onFileChange={(file) => updateField('document_photo', file)}
          error={errors.document_photo}
          disabled={isSubmitting}
        />
        <FieldError id="document_photo-error" message={errors.document_photo} />
      </div>

      <button type="submit" className={styles.submit} disabled={isSubmitting}>
        {isSubmitting ? 'Registering…' : 'Register patient'}
      </button>
    </form>
  )
}
