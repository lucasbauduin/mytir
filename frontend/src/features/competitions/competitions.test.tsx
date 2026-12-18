import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { CompetitionForm } from '@/features/competitions/competition-form'
import { CompetitionLifecycleActions } from '@/features/competitions/competition-lifecycle-actions'
import { CompetitionList } from '@/features/competitions/competition-list'
import { createQueryClient } from '@/lib/query-client'

const range = {
  id: 'r1',
  name: 'Stand couvert',
  address: '1 rue du Tir',
  postal_code: '69000',
  city: 'Lyon',
  additional_info: null,
  is_active: false,
}
const discipline = {
  id: 'd1',
  name: 'Carabine',
  description: null,
  is_active: false,
}
const competition = {
  id: 'c1',
  name: 'Open d’automne',
  description: null,
  start_date: '2026-10-10',
  end_date: '2026-10-11',
  status: 'CANCELLED' as const,
  season: { id: 's1', name: '2026-2027', is_active: true },
  shooting_range: range,
  disciplines: [discipline],
}

function json(body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status: 200,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function stubApi() {
  vi.stubGlobal(
    'fetch',
    vi.fn<typeof fetch>((input) => {
      const url = String(input)
      if (url.includes('/competitions')) return json({ data: [competition] })
      if (url.includes('/shooting-ranges')) return json({ data: [range] })
      return json({ data: [discipline] })
    }),
  )
}

function renderUi(ui: React.ReactElement) {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('compétitions', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('affiche le statut Annulée sans lien de création pour un compétiteur', async () => {
    stubApi()
    renderUi(<CompetitionList manager={false} />)
    expect(await screen.findByText(/Annulée/)).toBeInTheDocument()
    expect(screen.queryByText('Nouvelle compétition')).not.toBeInTheDocument()
  })

  it('verrouille les champs selon les droits d’édition', async () => {
    stubApi()
    renderUi(
      <CompetitionForm
        competition={{
          ...competition,
          can_edit: true,
          can_edit_planning: false,
        }}
      />,
    )
    expect(await screen.findByLabelText('Nom')).toBeEnabled()
    expect(screen.getByLabelText('Date de début')).toBeDisabled()
    expect(screen.getByLabelText(/Carabine/)).toBeDisabled()
    expect(screen.getByText(/Carabine \(inactive\)/)).toBeInTheDocument()
  })
})

describe('cycle de vie', () => {
  afterEach(() => vi.unstubAllGlobals())

  const published = {
    ...competition,
    status: 'PUBLISHED' as const,
    allowed_transitions: ['REGISTRATIONS_OPEN', 'DRAFT', 'CANCELLED'] as (
      'REGISTRATIONS_OPEN' | 'DRAFT' | 'CANCELLED'
    )[],
    can_delete: false,
  }

  it('demande confirmation puis affiche l’erreur par code', async () => {
    const fetchMock = vi.fn<typeof fetch>((input, init) => {
      if (String(input).endsWith('/status') && init?.method === 'POST') {
        return Promise.resolve(
          new Response(
            JSON.stringify({
              message: 'x',
              code: 'COMPETITION_DRAFT_HAS_REGISTRATIONS',
            }),
            { status: 422, headers: { 'Content-Type': 'application/json' } },
          ),
        )
      }
      return json({})
    })
    vi.stubGlobal('fetch', fetchMock)
    const user = userEvent.setup()
    renderUi(<CompetitionLifecycleActions competition={published} />)

    expect(
      screen.queryByRole('button', { name: 'Supprimer le brouillon' }),
    ).not.toBeInTheDocument()
    await user.click(
      screen.getByRole('button', { name: 'Repasser en brouillon' }),
    )
    expect(
      fetchMock.mock.calls.some(([url]) => String(url).endsWith('/status')),
    ).toBe(false)
    await user.click(screen.getByRole('button', { name: 'Confirmer' }))

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Retour en brouillon impossible : des inscriptions existent.',
    )
  })

  it('propose l’archivage d’une compétition annulée', () => {
    stubApi()
    renderUi(
      <CompetitionLifecycleActions
        competition={{
          ...competition,
          allowed_transitions: [],
          can_archive: true,
        }}
      />,
    )
    expect(screen.getByRole('button', { name: 'Archiver' })).toBeInTheDocument()
  })
})
