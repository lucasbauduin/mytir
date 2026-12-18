import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { RegisterControl } from '@/features/registrations/register-control'
import { createQueryClient } from '@/lib/query-client'

function json(body: unknown, status = 200) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function renderControl(registered = false) {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <RegisterControl seriesId="sr1" manager={false} registered={registered} />
    </QueryClientProvider>,
  )
}

describe('inscription', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('affiche le message d’erreur du code métier', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json({ message: 'x', code: 'REGISTRATION_SERIES_FULL' }, 422),
      ),
    )
    const user = userEvent.setup()
    renderControl()
    await user.click(screen.getByRole('button', { name: 'S’inscrire' }))
    expect(
      await screen.findByText('La capacité de cette série est atteinte.'),
    ).toBeInTheDocument()
  })

  it('masque le bouton quand le compétiteur est déjà inscrit', () => {
    renderControl(true)
    expect(
      screen.queryByRole('button', { name: 'S’inscrire' }),
    ).not.toBeInTheDocument()
    expect(screen.getByText(/Vous êtes inscrit/)).toBeInTheDocument()
  })
})
