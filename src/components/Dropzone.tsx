import { useRef, useState, type DragEvent } from 'react'
import styles from './Dropzone.module.css'

interface DropzoneProps {
  file: File | null
  onFileChange: (file: File | null) => void
  error?: string
  disabled?: boolean
}

export function Dropzone({ file, onFileChange, error, disabled }: DropzoneProps) {
  const inputRef = useRef<HTMLInputElement>(null)
  const [isDragging, setIsDragging] = useState(false)

  function handleDrop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault()
    setIsDragging(false)

    if (disabled) {
      return
    }

    onFileChange(event.dataTransfer.files[0] ?? null)
  }

  return (
    <div
      className={`${styles.zone} ${isDragging ? styles.dragging : ''} ${error ? styles.invalid : ''}`}
      role="group"
      aria-label="Document photo upload"
      onDragEnter={(event) => {
        event.preventDefault()
        setIsDragging(true)
      }}
      onDragOver={(event) => event.preventDefault()}
      onDragLeave={(event) => {
        if (!event.currentTarget.contains(event.relatedTarget as Node)) {
          setIsDragging(false)
        }
      }}
      onDrop={handleDrop}
    >
      <input
        ref={inputRef}
        id="document_photo"
        className="visuallyHidden"
        type="file"
        accept=".jpg,image/jpeg"
        disabled={disabled}
        onChange={(event) => onFileChange(event.target.files?.[0] ?? null)}
        aria-describedby={error ? 'document_photo-error' : undefined}
        aria-invalid={Boolean(error)}
      />
      <label htmlFor="document_photo" className={styles.selectLabel}>
        <span className={styles.title}>
          {isDragging ? 'Drop the image here' : 'Drag and drop a JPG'}
        </span>
        <span className={styles.hint}>or click to choose a file</span>
      </label>
      {file && (
        <div className={styles.file}>
          <span className={styles.filename}>{file.name}</span>
          <button
            type="button"
            className={styles.remove}
            disabled={disabled}
            onClick={() => {
              onFileChange(null)
              if (inputRef.current) {
                inputRef.current.value = ''
              }
            }}
          >
            Remove
          </button>
        </div>
      )}
    </div>
  )
}
