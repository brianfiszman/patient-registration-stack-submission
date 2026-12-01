import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPatient, listPatients } from './api/patients'
import App from './App'
import type { Patient } from './types/patient'

vi.mock('./api/patients', async (importOriginal) => {
  const actual = await importOriginal<typeof import('./api/patients')>()
  return {
    ...actual,
    listPatients: vi.fn(),
    createPatient: vi.fn(),
  }
})

const patient: Patient = {
  id: 1,
  full_name: 'Ada Lovelace',
  email: 'ada@gmail.com',
  country_code: '+598',
  phone_number: '99123456',
  document_photo_url: 'http://localhost:8000/storage/patients/ada.jpg',
}

beforeEach(() => {
  vi.clearAllMocks()
})

describe('App', () => {
  it('shows the empty state and opens the registration form', async () => {
    const user = userEvent.setup()
    vi.mocked(listPatients).mockResolvedValue([])
    render(<App />)

    expect(await screen.findByText('No patients yet')).toBeInTheDocument()

    await user.click(screen.getAllByRole('button', { name: /Add Patient/ })[0])

    expect(screen.getByRole('dialog', { name: 'Add patient' })).toBeInTheDocument()
  })

  it('shows a retry action when loading fails', async () => {
    const user = userEvent.setup()
    vi.mocked(listPatients).mockRejectedValueOnce(new Error('Offline')).mockResolvedValueOnce([])
    render(<App />)

    expect(await screen.findByRole('alert')).toHaveTextContent('Patients could not be loaded')

    await user.click(screen.getByRole('button', { name: 'Try again' }))

    expect(await screen.findByText('No patients yet')).toBeInTheDocument()
  })

  it('closes only the error modal and preserves the form after a failed request', async () => {
    const user = userEvent.setup()
    vi.mocked(listPatients).mockResolvedValue([])
    vi.mocked(createPatient).mockRejectedValue(new Error('Network unavailable'))
    render(<App />)

    await screen.findByText('No patients yet')
    await user.click(screen.getAllByRole('button', { name: /Add Patient/ })[0])
    await user.type(screen.getByLabelText('Full name'), 'Ada Lovelace')
    await user.type(screen.getByLabelText('Email address'), 'ada@gmail.com')
    await user.type(screen.getByLabelText('Phone number'), '99123456')
    await user.upload(
      screen.getByLabelText('Document photo'),
      new File(['jpeg'], 'document.jpg', { type: 'image/jpeg' }),
    )
    await user.click(screen.getByRole('button', { name: 'Register patient' }))

    expect(await screen.findByText('Something went wrong')).toBeInTheDocument()
    expect(screen.getByLabelText('Full name')).toHaveValue('Ada Lovelace')

    await user.keyboard('{Escape}')

    expect(screen.queryByText('Something went wrong')).not.toBeInTheDocument()
    expect(screen.getByRole('dialog', { name: 'Add patient' })).toBeInTheDocument()
    expect(screen.getByLabelText('Full name')).toHaveValue('Ada Lovelace')
  })

  it('refreshes the list after a successful registration', async () => {
    const user = userEvent.setup()
    vi.mocked(listPatients).mockResolvedValueOnce([]).mockResolvedValueOnce([patient])
    vi.mocked(createPatient).mockResolvedValue(patient)
    render(<App />)

    await screen.findByText('No patients yet')
    await user.click(screen.getAllByRole('button', { name: /Add Patient/ })[0])
    await user.type(screen.getByLabelText('Full name'), 'Ada Lovelace')
    await user.type(screen.getByLabelText('Email address'), 'ada@gmail.com')
    await user.type(screen.getByLabelText('Phone number'), '99123456')
    await user.upload(
      screen.getByLabelText('Document photo'),
      new File(['jpeg'], 'document.jpg', { type: 'image/jpeg' }),
    )
    await user.click(screen.getByRole('button', { name: 'Register patient' }))

    expect(await screen.findByText('Patient registered')).toBeInTheDocument()
    expect(
      await screen.findByRole('img', { name: 'Document photo of Ada Lovelace' }),
    ).toBeInTheDocument()
    await waitFor(() => expect(listPatients).toHaveBeenCalledTimes(2))
  })
})
