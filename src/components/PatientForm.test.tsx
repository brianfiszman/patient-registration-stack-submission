import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import type { Patient } from '../types/patient'
import { PatientForm } from './PatientForm'

const patient: Patient = {
  id: 1,
  full_name: 'Ada Lovelace',
  email: 'ada@gmail.com',
  country_code: '+598',
  phone_number: '99123456',
  document_photo_url: 'http://localhost:8000/storage/patients/ada.jpg',
}

describe('PatientForm', () => {
  it('shows field errors only after submit', async () => {
    const user = userEvent.setup()
    const onSubmit = vi.fn()
    render(<PatientForm onSubmit={onSubmit} onSuccess={vi.fn()} onError={vi.fn()} />)

    expect(screen.queryByText('The full name is required.')).not.toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Register patient' }))

    expect(screen.getByText('The full name is required.')).toBeInTheDocument()
    expect(screen.getByText('The email address is required.')).toBeInTheDocument()
    expect(screen.getByText('The phone number is required.')).toBeInTheDocument()
    expect(screen.getByText('The document photo is required.')).toBeInTheDocument()
    expect(onSubmit).not.toHaveBeenCalled()
  })

  it('submits valid data and reports success', async () => {
    const user = userEvent.setup()
    const onSubmit = vi.fn().mockResolvedValue(patient)
    const onSuccess = vi.fn()
    render(<PatientForm onSubmit={onSubmit} onSuccess={onSuccess} onError={vi.fn()} />)

    await user.type(screen.getByLabelText('Full name'), 'Ada Lovelace')
    await user.type(screen.getByLabelText('Email address'), 'ada@gmail.com')
    await user.type(screen.getByLabelText('Phone number'), '99123456')
    await user.upload(
      screen.getByLabelText('Document photo'),
      new File(['jpeg'], 'document.jpg', { type: 'image/jpeg' }),
    )
    await user.click(screen.getByRole('button', { name: 'Register patient' }))

    await waitFor(() => expect(onSubmit).toHaveBeenCalledTimes(1))
    expect(onSuccess).toHaveBeenCalledWith(patient)
  })

  it('rejects a PNG selected in the dropzone', async () => {
    const user = userEvent.setup()
    const onSubmit = vi.fn()
    render(<PatientForm onSubmit={onSubmit} onSuccess={vi.fn()} onError={vi.fn()} />)

    await user.type(screen.getByLabelText('Full name'), 'Ada Lovelace')
    await user.type(screen.getByLabelText('Email address'), 'ada@gmail.com')
    await user.type(screen.getByLabelText('Phone number'), '99123456')
    fireEvent.change(screen.getByLabelText('Document photo'), {
      target: {
        files: [new File(['png'], 'document.png', { type: 'image/png' })],
      },
    })
    await user.click(screen.getByRole('button', { name: 'Register patient' }))

    expect(screen.getByText('Only .jpg images are accepted.')).toBeInTheDocument()
    expect(onSubmit).not.toHaveBeenCalled()
  })
})
