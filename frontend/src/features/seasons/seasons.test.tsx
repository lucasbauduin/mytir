import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { CategoryDisplay } from '@/features/seasons/category-display'
import { RuleList } from '@/features/seasons/rule-list'
import { SeasonForm } from '@/features/seasons/season-form'
import { createQueryClient } from '@/lib/query-client'

const season = {
  id: 's1',
  name: 'Saison 2026',
  start_date: '2026-09-01',
  end_date: '2027-08-31',
  is_active: true,
  has_started: true,
}

function json(status: number, body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function stubApi(handler: (method: string, path: string) => Promise<Response>) {
  vi.stubGlobal(
    'fetch',
    vi.fn<typeof fetch>((input, init) =>
      String(input).includes('csrf-cookie')
        ? Promise.resolve(new Response(null, { status: 204 }))
        : handler(init?.method ?? 'GET', String(input)),
    ),
  )
}

function renderUi(ui: React.ReactElement) {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('saisons et catégories', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('affiche « non calculée » sans catégorie', () => {
    renderUi(<CategoryDisplay category={{ status: 'not_computed' }} />)
    expect(screen.getByText('non calculée')).toBeInTheDocument()
  })

  it('affiche le code et le nom de la catégorie calculée', () => {
    renderUi(
      <CategoryDisplay
        category={{ status: 'computed', code: 'J1', name: 'Junior' }}
      />,
    )
    expect(screen.getByText('J1 · Junior')).toBeInTheDocument()
  })

  it('fige les dates d’une saison commencée', () => {
    renderUi(<SeasonForm season={season} />)
    expect(screen.getByLabelText('Début (inclus)')).toBeDisabled()
    expect(screen.getByLabelText('Fin (incluse)')).toBeDisabled()
  })

  it('refuse une fin antérieure au début', async () => {
    stubApi(() => json(200, {}))
    renderUi(<SeasonForm />)
    await userEvent.type(screen.getByLabelText('Nom'), 'S')
    await userEvent.type(screen.getByLabelText('Début (inclus)'), '2027-01-02')
    await userEvent.type(screen.getByLabelText('Fin (incluse)'), '2027-01-01')
    await userEvent.click(
      screen.getByRole('button', { name: 'Créer la saison' }),
    )
    expect(
      await screen.findByText(
        'La fin doit être postérieure ou égale au début.',
      ),
    ).toBeInTheDocument()
  })

  it('liste les règles en lecture seule pour une saison commencée', async () => {
    stubApi(() =>
      json(200, {
        data: [
          {
            id: 'r1',
            code: 'J1',
            sex: 'M',
            min_birth_date: '2010-01-01',
            max_birth_date: null,
            age_category: { id: 'c1', name: 'Junior' },
          },
        ],
      }),
    )
    renderUi(<RuleList season={season} />)
    expect(await screen.findByText('J1')).toBeInTheDocument()
    await waitFor(() =>
      expect(screen.queryByRole('button', { name: 'Modifier' })).toBeNull(),
    )
    expect(
      screen.queryByRole('button', { name: 'Ajouter la règle' }),
    ).toBeNull()
  })
})
