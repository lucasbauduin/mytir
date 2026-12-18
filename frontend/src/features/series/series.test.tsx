import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'

import type { Competition } from '@/features/competitions/schemas'
import { SeriesSection } from '@/features/series/series-section'
import { createQueryClient } from '@/lib/query-client'

const competition: Competition = {
  id: 'c1',
  name: 'Open',
  description: null,
  start_date: '2027-03-06',
  end_date: '2027-03-07',
  status: 'PUBLISHED',
  season: { id: 's1', name: '2026-2027', is_active: true },
  shooting_range: {
    id: 'r1',
    name: 'Stand',
    address: 'a',
    postal_code: '69000',
    city: 'Lyon',
    additional_info: null,
    is_active: true,
  },
  disciplines: [
    { id: 'd1', name: 'Carabine', description: null, is_active: true },
  ],
}

const item = {
  id: 'sr1',
  competition_id: 'c1',
  discipline: { id: 'd1', name: 'Carabine' },
  date: '2027-03-06',
  start_time: '09:00',
  end_time: '10:00',
  capacity: 8,
  is_cancelled: false,
  can_edit: true,
  can_edit_schedule: false,
}

function json(body: unknown, status = 200) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function renderSection(manager: boolean, c = competition) {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <SeriesSection competition={c} manager={manager} />
    </QueryClientProvider>,
  )
}

describe('séries', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('liste les séries sans contrôle d’écriture pour un compétiteur', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => json({ data: [item] })),
    )
    renderSection(false)
    expect(await screen.findByText(/09:00–10:00/)).toBeInTheDocument()
    expect(screen.queryByText('Modifier')).not.toBeInTheDocument()
    expect(screen.queryByText('Ajouter une série')).not.toBeInTheDocument()
  })

  it('affiche l’état vide et masque l’ajout si la compétition est terminée', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => json({ data: [] })),
    )
    renderSection(true, { ...competition, status: 'FINISHED' })
    expect(await screen.findByText(/Aucune série/)).toBeInTheDocument()
    expect(screen.queryByText('Ajouter une série')).not.toBeInTheDocument()
  })

  it('valide la saisie et affiche l’erreur serveur par code', async () => {
    const fetchMock = vi.fn<typeof fetch>((_input, init) =>
      init?.method === 'POST'
        ? json({ message: 'x', code: 'SERIES_OVERLAP' }, 422)
        : json({ data: [] }),
    )
    vi.stubGlobal('fetch', fetchMock)
    const user = userEvent.setup()
    renderSection(true)
    await screen.findByText(/Aucune série/)

    await user.click(screen.getByRole('button', { name: 'Ajouter la série' }))
    expect(
      await screen.findByText('Choisissez une discipline.'),
    ).toBeInTheDocument()
    expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'POST')).toBe(
      false,
    )

    await user.selectOptions(screen.getByLabelText('Discipline'), 'd1')
    await user.type(screen.getByLabelText('Date'), '2027-03-06')
    await user.type(screen.getByLabelText('Début'), '10:00')
    await user.type(screen.getByLabelText('Fin'), '09:00')
    await user.type(screen.getByLabelText('Capacité'), '5')
    await user.click(screen.getByRole('button', { name: 'Ajouter la série' }))
    expect(
      await screen.findByText(
        'L’heure de fin doit être postérieure à l’heure de début.',
      ),
    ).toBeInTheDocument()

    await user.clear(screen.getByLabelText('Fin'))
    await user.type(screen.getByLabelText('Fin'), '11:00')
    await user.click(screen.getByRole('button', { name: 'Ajouter la série' }))
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Cette série chevauche une autre série de la même discipline.',
    )
  })

  it('verrouille date et horaires quand des inscriptions sont confirmées', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => json({ data: [item] })),
    )
    const user = userEvent.setup()
    renderSection(true)
    await user.click(await screen.findByRole('button', { name: 'Modifier' }))
    expect(screen.getAllByLabelText('Date')[0]).toBeDisabled()
    expect(screen.getAllByLabelText('Capacité')[0]).toBeEnabled()
  })

  it('demande confirmation avant d’annuler une série puis affiche l’erreur par code', async () => {
    const fetchMock = vi.fn<typeof fetch>((_input, init) =>
      init?.method === 'POST'
        ? json({ message: 'x', code: 'SERIES_ALREADY_CANCELLED' }, 422)
        : json({ data: [{ ...item, can_cancel: true, can_delete: true }] }),
    )
    vi.stubGlobal('fetch', fetchMock)
    const user = userEvent.setup()
    renderSection(true)

    await user.click(
      await screen.findByRole('button', { name: 'Annuler la série' }),
    )
    expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'POST')).toBe(
      false,
    )
    await user.click(screen.getByRole('button', { name: 'Confirmer' }))
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Cette série est déjà annulée.',
    )
  })

  it('refuse l’affichage des actions sans droit et signale le refus de suppression', async () => {
    const fetchMock = vi.fn<typeof fetch>((_input, init) =>
      init?.method === 'DELETE'
        ? json({ message: 'x', code: 'SERIES_HAS_REGISTRATION_HISTORY' }, 422)
        : json({ data: [{ ...item, can_cancel: false, can_delete: true }] }),
    )
    vi.stubGlobal('fetch', fetchMock)
    const user = userEvent.setup()
    renderSection(true)

    expect(
      screen.queryByRole('button', { name: 'Annuler la série' }),
    ).not.toBeInTheDocument()
    await user.click(
      await screen.findByRole('button', { name: 'Supprimer la série' }),
    )
    await user.click(screen.getByRole('button', { name: 'Confirmer' }))
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'des inscriptions, même annulées',
    )
  })
})
