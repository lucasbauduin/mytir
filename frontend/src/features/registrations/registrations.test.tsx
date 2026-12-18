import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { CancelRegistration } from '@/features/registrations/cancel-registration'
import { MyRegistrationHistory } from '@/features/registrations/registration-history'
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

describe('annulation et historique', () => {
  afterEach(() => vi.unstubAllGlobals())

  function renderWith(node: React.ReactNode) {
    render(
      <QueryClientProvider client={createQueryClient()}>
        {node}
      </QueryClientProvider>,
    )
  }

  it('demande confirmation puis affiche l’erreur métier', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json({ message: 'x', code: 'REGISTRATION_NOT_OPEN' }, 422),
      ),
    )
    const user = userEvent.setup()
    renderWith(<CancelRegistration registrationId="r1" manager={false} />)
    expect(
      screen.queryByLabelText('Commentaire interne (facultatif)'),
    ).not.toBeInTheDocument()
    await user.click(
      screen.getByRole('button', { name: 'Annuler l’inscription' }),
    )
    await user.click(
      screen.getByRole('button', { name: 'Confirmer l’annulation' }),
    )
    expect(
      await screen.findByText(
        'Les inscriptions ne sont pas ouvertes pour cette compétition.',
      ),
    ).toBeInTheDocument()
  })

  it('propose le commentaire interne à la gestion uniquement', async () => {
    const user = userEvent.setup()
    renderWith(<CancelRegistration registrationId="r1" manager />)
    await user.click(
      screen.getByRole('button', { name: 'Annuler l’inscription' }),
    )
    expect(
      screen.getByLabelText('Commentaire interne (facultatif)'),
    ).toBeInTheDocument()
  })

  it('affiche la chronologie avec le motif', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json({
          data: [
            {
              id: 'r1',
              status: 'CANCELLED',
              attendance_status: 'NOT_RECORDED',
              created_at: '2027-01-01T10:00:00+01:00',
              cancellation_reason: 'SERIES_CANCELLED',
              series: {
                id: 's1',
                date: '2027-03-06',
                start_time: '09:00',
                end_time: '10:00',
                is_cancelled: true,
                discipline: { id: 'd', name: 'Carabine' },
                competition: { id: 'c', name: 'Open' },
              },
              events: [
                {
                  type: 'REGISTERED',
                  at: '2027-01-01T10:00:00+01:00',
                  origin: 'COMPETITOR',
                },
                {
                  type: 'CANCELLED',
                  at: '2027-01-02T10:00:00+01:00',
                  origin: 'SYSTEM',
                  reason: 'SERIES_CANCELLED',
                },
              ],
            },
          ],
          meta: { current_page: 1, last_page: 1, total: 1 },
        }),
      ),
    )
    renderWith(<MyRegistrationHistory />)
    expect(await screen.findByText(/Série annulée/)).toBeInTheDocument()
    expect(screen.getByText(/Système/)).toBeInTheDocument()
  })
})
