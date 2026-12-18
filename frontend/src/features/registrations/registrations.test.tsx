import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { ChangeRegistration } from '@/features/registrations/change-registration'
import { CancelRegistration } from '@/features/registrations/cancel-registration'
import { MyRegistrations } from '@/features/registrations/my-registrations'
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
                competition_id: 'c1',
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

describe('changement de série et correction exceptionnelle', () => {
  afterEach(() => vi.unstubAllGlobals())

  const seriesList = {
    data: [
      {
        id: 's1',
        competition_id: 'c1',
        date: '2027-03-06',
        start_time: '09:00',
        end_time: '10:00',
        capacity: 2,
        is_cancelled: false,
        discipline: { id: 'd1', name: 'Pistolet' },
      },
      {
        id: 's2',
        competition_id: 'c1',
        date: '2027-03-06',
        start_time: '11:00',
        end_time: '12:00',
        capacity: 2,
        is_cancelled: false,
        discipline: { id: 'd1', name: 'Pistolet' },
      },
    ],
  }

  function renderWith(node: React.ReactNode) {
    render(
      <QueryClientProvider client={createQueryClient()}>
        {node}
      </QueryClientProvider>,
    )
  }

  it('exclut la série actuelle et affiche l’erreur métier', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>((input, init) =>
        String(input).includes('/change') && init?.method === 'POST'
          ? json({ message: 'x', code: 'REGISTRATION_OVERLAP' }, 422)
          : json(seriesList),
      ),
    )
    const user = userEvent.setup()
    renderWith(
      <ChangeRegistration
        registrationId="r1"
        competitionId="c1"
        currentSeriesId="s1"
      />,
    )
    await user.click(screen.getByRole('button', { name: 'Changer de série' }))
    const select = await screen.findByLabelText('Nouvelle série')
    expect(await screen.findAllByRole('option')).toHaveLength(2)
    await user.selectOptions(select, 's2')
    await user.click(
      screen.getByRole('button', { name: 'Confirmer le changement' }),
    )
    expect(
      await screen.findByText(
        'Le compétiteur est déjà inscrit à une série qui chevauche celle-ci.',
      ),
    ).toBeInTheDocument()
  })

  it('exige confirmation et justification pour une correction exceptionnelle', async () => {
    const fetchMock = vi.fn<typeof fetch>(() => json(seriesList))
    vi.stubGlobal('fetch', fetchMock)
    const user = userEvent.setup()
    renderWith(
      <ChangeRegistration
        registrationId="r1"
        competitionId="c1"
        currentSeriesId="s1"
        correction
      />,
    )
    await user.click(screen.getByRole('button', { name: 'Changer de série' }))
    await screen.findByRole('option', { name: /11:00/ })
    await user.selectOptions(screen.getByLabelText('Nouvelle série'), 's2')
    const confirm = screen.getByRole('button', {
      name: 'Confirmer le changement',
    })
    expect(confirm).toBeDisabled()
    await user.type(
      screen.getByLabelText('Justification de la correction'),
      'Erreur de saisie',
    )
    expect(confirm).toBeDisabled()
    await user.click(
      screen.getByLabelText('Je confirme cette correction exceptionnelle'),
    )
    expect(confirm).toBeEnabled()
  })

  it('demande aussi la justification pour annuler après clôture', async () => {
    const user = userEvent.setup()
    renderWith(<CancelRegistration registrationId="r1" manager correction />)
    await user.click(
      screen.getByRole('button', { name: 'Annuler l’inscription' }),
    )
    expect(
      screen.getByRole('button', { name: 'Confirmer l’annulation' }),
    ).toBeDisabled()
    expect(
      screen.getByLabelText('Justification de la correction'),
    ).toBeInTheDocument()
  })
})

describe('mes résultats', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('affiche le score du compétiteur dans ses inscriptions', async () => {
    const registration = (id: string, result: unknown) => ({
      id,
      status: 'CONFIRMED',
      attendance_status: 'PRESENT',
      result,
      created_at: '2027-01-01T10:00:00+00:00',
      series: {
        id: `s-${id}`,
        date: '2027-03-06',
        start_time: '09:00',
        end_time: '10:00',
        is_cancelled: false,
        discipline: { id: 'd1', name: 'Carabine' },
        competition: { id: 'c1', name: 'Open', status: 'REGISTRATIONS_CLOSED' },
      },
    })
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json({
          data: [
            registration('r1', {
              score: '245.50',
              updated_at: '2027-03-06T10:00:00+00:00',
            }),
            registration('r2', null),
          ],
          meta: { current_page: 1, last_page: 1, total: 2 },
        }),
      ),
    )
    render(
      <QueryClientProvider client={createQueryClient()}>
        <MemoryRouter>
          <MyRegistrations />
        </MemoryRouter>
      </QueryClientProvider>,
    )
    expect(await screen.findByText(/Résultat : 245,50/)).toBeInTheDocument()
    expect(screen.getAllByText(/Résultat :/)).toHaveLength(1)
  })
})
