import { useCallback, useState } from 'react'
import { createPatient } from './api/patients'
import { Modal } from './components/Modal'
import { PatientCard } from './components/PatientCard'
import { PatientForm } from './components/PatientForm'
import { StatusModal, type SubmissionResult } from './components/StatusModal'
import { usePatients } from './hooks/usePatients'
import styles from './App.module.css'

export default function App() {
  const { patients, status, refresh } = usePatients()
  const [formOpen, setFormOpen] = useState(false)
  const [result, setResult] = useState<SubmissionResult | null>(null)

  const closeForm = useCallback(() => setFormOpen(false), [])
  const closeResult = useCallback(() => setResult(null), [])

  function handleSuccess(patientName: string) {
    setFormOpen(false)
    setResult({
      type: 'success',
      message: `${patientName} was registered successfully.`,
    })
    void refresh()
  }

  function handleError(message: string) {
    setResult({
      type: 'error',
      message,
    })
  }

  return (
    <div className={styles.shell}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Patient management</p>
          <h1>Patient registration</h1>
          <p className={styles.subtitle}>
            Register patients and keep their information in one place.
          </p>
        </div>
        <button type="button" className={styles.addButton} onClick={() => setFormOpen(true)}>
          <span aria-hidden="true">+</span>
          Add Patient
        </button>
      </header>

      <main>
        <section className={styles.listSection} aria-labelledby="patients-heading">
          <div className={styles.listHeading}>
            <div>
              <h2 id="patients-heading">Patients</h2>
              <p>{status === 'ready' ? `${patients.length} registered` : 'Registered patients'}</p>
            </div>
          </div>

          {status === 'loading' && (
            <div className={styles.grid} aria-label="Loading patients" aria-busy="true">
              {[0, 1, 2].map((item) => (
                <div key={item} className={styles.skeleton} aria-hidden="true" />
              ))}
            </div>
          )}

          {status === 'error' && (
            <div className={styles.state} role="alert">
              <span className={styles.stateIcon} aria-hidden="true">
                !
              </span>
              <h3>Patients could not be loaded</h3>
              <p>Check the API connection and try again.</p>
              <button
                type="button"
                className={styles.secondaryButton}
                onClick={() => void refresh()}
              >
                Try again
              </button>
            </div>
          )}

          {status === 'ready' && patients.length === 0 && (
            <div className={styles.state}>
              <span className={styles.stateIcon} aria-hidden="true">
                +
              </span>
              <h3>No patients yet</h3>
              <p>Add the first patient to see their card here.</p>
              <button
                type="button"
                className={styles.secondaryButton}
                onClick={() => setFormOpen(true)}
              >
                Add Patient
              </button>
            </div>
          )}

          {status === 'ready' && patients.length > 0 && (
            <div className={styles.grid}>
              {patients.map((patient) => (
                <PatientCard key={patient.id} patient={patient} />
              ))}
            </div>
          )}
        </section>
      </main>

      <Modal
        open={formOpen}
        active={!result}
        onClose={closeForm}
        titleId="patient-form-title"
        className={styles.formDialog}
      >
        <PatientForm
          onSubmit={createPatient}
          onSuccess={(patient) => handleSuccess(patient.full_name)}
          onError={handleError}
        />
      </Modal>

      <StatusModal result={result} onClose={closeResult} />
    </div>
  )
}
