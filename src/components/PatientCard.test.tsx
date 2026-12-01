import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import type { Patient } from '../types/patient'
import { PatientCard } from './PatientCard'

const patient: Patient = {
  id: 1,
  full_name: 'Ada Lovelace',
  email: 'ada@gmail.com',
  country_code: '+598',
  phone_number: '99123456',
  document_photo_url: 'http://localhost:8000/storage/patients/ada.jpg',
}

describe('PatientCard', () => {
  it('shows the name and photo before expansion', () => {
    render(<PatientCard patient={patient} />)

    expect(screen.getByText('Ada Lovelace')).toBeVisible()
    expect(screen.getByRole('img', { name: 'Document photo of Ada Lovelace' })).toHaveAttribute(
      'src',
      patient.document_photo_url,
    )
    expect(screen.getByRole('button')).toHaveAttribute('aria-expanded', 'false')
    expect(screen.getByText('ada@gmail.com').closest('[aria-hidden="true"]')).not.toBeNull()
  })

  it('expands and collapses patient details', async () => {
    const user = userEvent.setup()
    render(<PatientCard patient={patient} />)

    const button = screen.getByRole('button', { name: /Ada Lovelace/ })
    await user.click(button)

    expect(button).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getByText('ada@gmail.com').closest('[aria-hidden="false"]')).not.toBeNull()
    expect(screen.getByText('+598 99123456')).toBeVisible()

    await user.click(button)

    expect(button).toHaveAttribute('aria-expanded', 'false')
    expect(screen.getByText('ada@gmail.com').closest('[aria-hidden="true"]')).not.toBeNull()
  })
})
