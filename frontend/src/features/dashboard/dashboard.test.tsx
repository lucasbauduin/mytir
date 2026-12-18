import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { CompetitorDashboard } from '@/features/dashboard/competitor-dashboard'
import { HomeEntry } from '@/pages/home-entry'

const series = {
  date: '2027-01-10',
  start_time: '09:00',
  end_time: '10:30',
  is_cancelled: false,
  discipline: { name: 'Carabine' },
  competition: { id: 'c1', name: 'Open d’hiver', status: 'REGISTRATIONS_OPEN' },
}

const dashboard = {
  next_competitions: [
    {
      id: 'c1',
      name: 'Open d’hiver',
      status: 'REGISTRATIONS_OPEN',
      series_count: 2,
      next_series: series,
    },
  ],
  registrations: [{ id: 'r1', series }],
  registrations_count: 12,
  recent_results: [
    { score: '95.50', updated_at: '2026-11-01T10:00:00+01:00', series },
  ],
  category: {
    status: 'computed',
    reason: null,
    code: 'S1H',
    name: 'Senior 1',
    season: { id: 's1', name: 'Saison 2026-2027' },
  },
  upcoming_reminders: [
    { type: 'EVENING_BEFORE', due_at: '2027-01-09T18:00:00+01:00', series },
  ],
}
const empty = {
  next_competitions: [],
  registrations: [],
  registrations_count: 0,
  recent_results: [],
  category: {
    status: 'not_computed',
    reason: 'no_season',
    code: null,
    name: null,
    season: null,
  },
  upcoming_reminders: [],
}

function json(status: number, body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function renderUi(ui: React.ReactNode, path = '/') {
  render(
    <QueryClientProvider
      client={
        new QueryClient({ defaultOptions: { queries: { retry: false } } })
      }
    >
      <MemoryRouter initialEntries={[path]}>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('CompetitorDashboard', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('shows every block with its links', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => json(200, { data: dashboard })),
    )
    renderUi(<CompetitorDashboard />)

    expect(await screen.findByText(/2 séries/)).toBeInTheDocument()
    expect(
      screen.getAllByRole('link', { name: 'Open d’hiver' })[0],
    ).toHaveAttribute('href', '/competitions/c1')
    expect(
      screen.getByText(/1 sur 12 inscriptions affichées/),
    ).toBeInTheDocument()
    expect(screen.getByText('95.50')).toBeInTheDocument()
    expect(screen.getByText('Senior 1')).toBeInTheDocument()
    expect(screen.getByText(/La veille au soir/)).toBeInTheDocument()
    expect(screen.getByText(/09\/01\/2027 18:00/)).toBeInTheDocument()
    expect(
      screen.getByRole('link', { name: 'Mes inscriptions' }),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('link', { name: 'Notifications' }),
    ).toBeInTheDocument()
  })

  it('shows empty states and the category reason', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => json(200, { data: empty })),
    )
    renderUi(<CompetitorDashboard />)

    expect(
      await screen.findByText(/aucune compétition à venir/i),
    ).toBeInTheDocument()
    expect(screen.getByText('Aucune inscription en cours.')).toBeInTheDocument()
    expect(
      screen.getByText('Aucun résultat pour le moment.'),
    ).toBeInTheDocument()
    expect(screen.getByText('Aucun rappel prévu.')).toBeInTheDocument()
    expect(screen.getByText(/Aucune saison ne couvre/)).toBeInTheDocument()
  })

  it('shows loading then an error with retry', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => json(500, { message: 'Erreur serveur.' })),
    )
    renderUi(<CompetitorDashboard />)

    expect(screen.getByRole('status')).toBeInTheDocument()
    expect(await screen.findByRole('alert')).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Réessayer' }),
    ).toBeInTheDocument()
  })
})

describe('HomeEntry', () => {
  afterEach(() => vi.unstubAllGlobals())

  const routes = (
    <Routes>
      <Route index element={<HomeEntry />} />
      <Route path="/tableau-de-bord" element={<p>Page tableau de bord</p>} />
    </Routes>
  )
  const me = (role: string) => ({
    data: {
      id: 'u',
      first_name: 'A',
      last_name: 'B',
      email: 'a@b.fr',
      phone: null,
      license_number: null,
      birth_date: null,
      sex: null,
      status: 'ACTIVE',
      role,
    },
  })

  it('redirects a competitor to the dashboard', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => json(200, me('COMPETITOR'))),
    )
    renderUi(routes)

    expect(await screen.findByText('Page tableau de bord')).toBeInTheDocument()
  })

  it('keeps the home page for sports management', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>((input) =>
        String(input).endsWith('/me')
          ? json(200, me('SPORTS_MANAGEMENT'))
          : json(200, { status: 'ok', database: 'up' }),
      ),
    )
    renderUi(routes)

    expect(
      await screen.findByRole('heading', { name: 'MyTir' }),
    ).toBeInTheDocument()
  })
})
