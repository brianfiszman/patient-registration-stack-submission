import { useCallback, useEffect, useState } from 'react'
import { listPatients } from '../api/patients'
import type { Patient } from '../types/patient'

type LoadStatus = 'loading' | 'ready' | 'error'

export function usePatients() {
  const [patients, setPatients] = useState<Patient[]>([])
  const [status, setStatus] = useState<LoadStatus>('loading')

  const load = useCallback((signal?: AbortSignal) => {
    return listPatients(signal)
      .then((result) => {
        setPatients(result)
        setStatus('ready')
      })
      .catch((error: unknown) => {
        if (error instanceof DOMException && error.name === 'AbortError') {
          return
        }

        setStatus('error')
      })
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    void load(controller.signal)

    return () => controller.abort()
  }, [load])

  const refresh = useCallback(() => {
    setStatus('loading')
    return load()
  }, [load])

  return { patients, status, refresh }
}
