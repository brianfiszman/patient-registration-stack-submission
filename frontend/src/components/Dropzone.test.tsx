import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { Dropzone } from './Dropzone'

describe('Dropzone', () => {
  it('accepts a JPG dropped onto the upload area', () => {
    const onFileChange = vi.fn()
    render(<Dropzone file={null} onFileChange={onFileChange} />)

    const file = new File(['jpeg'], 'document.jpg', { type: 'image/jpeg' })
    fireEvent.drop(screen.getByRole('group', { name: 'Document photo upload' }), {
      dataTransfer: { files: [file] },
    })

    expect(onFileChange).toHaveBeenCalledWith(file)
  })
})
