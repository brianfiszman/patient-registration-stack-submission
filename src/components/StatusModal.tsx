import { Modal } from './Modal'
import styles from './StatusModal.module.css'

export interface SubmissionResult {
  type: 'success' | 'error'
  message: string
}

interface StatusModalProps {
  result: SubmissionResult | null
  onClose: () => void
}

export function StatusModal({ result, onClose }: StatusModalProps) {
  return (
    <Modal
      open={Boolean(result)}
      onClose={onClose}
      titleId="status-title"
      className={styles.dialog}
    >
      {result && (
        <div className={styles.content}>
          <span className={`${styles.icon} ${styles[result.type]}`} aria-hidden="true">
            {result.type === 'success' ? '✓' : '!'}
          </span>
          <h2 id="status-title">
            {result.type === 'success' ? 'Patient registered' : 'Something went wrong'}
          </h2>
          <p>{result.message}</p>
          <button type="button" className={styles.button} onClick={onClose}>
            {result.type === 'success' ? 'Done' : 'Close'}
          </button>
        </div>
      )}
    </Modal>
  )
}
