import { useState } from 'react'
import type { Patient } from '../types/patient'
import styles from './PatientCard.module.css'

interface PatientCardProps {
  patient: Patient
}

export function PatientCard({ patient }: PatientCardProps) {
  const [expanded, setExpanded] = useState(false)
  const [imageFailed, setImageFailed] = useState(false)
  const detailsId = `patient-details-${patient.id}`
  const titleId = `patient-name-${patient.id}`
  const initials = patient.full_name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')

  return (
    <article className={`${styles.card} ${expanded ? styles.expanded : ''}`}>
      <button
        type="button"
        className={styles.summary}
        aria-expanded={expanded}
        aria-controls={detailsId}
        onClick={() => setExpanded((value) => !value)}
      >
        <span className={styles.photo}>
          {imageFailed ? (
            <span className={styles.fallback} aria-hidden="true">
              {initials}
            </span>
          ) : (
            <img
              src={patient.document_photo_url}
              alt={`Document photo of ${patient.full_name}`}
              onError={() => setImageFailed(true)}
            />
          )}
        </span>
        <span className={styles.name} id={titleId}>
          {patient.full_name}
        </span>
        <span className={styles.chevron} aria-hidden="true">
          {expanded ? '−' : '+'}
        </span>
      </button>
      <div
        id={detailsId}
        className={styles.details}
        aria-hidden={!expanded}
        aria-labelledby={titleId}
      >
        <div className={styles.detailsInner}>
          <dl className={styles.detailsList}>
            <div>
              <dt>Email</dt>
              <dd>{patient.email}</dd>
            </div>
            <div>
              <dt>Phone</dt>
              <dd>
                {patient.country_code} {patient.phone_number}
              </dd>
            </div>
          </dl>
        </div>
      </div>
    </article>
  )
}
