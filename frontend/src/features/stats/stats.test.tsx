import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { StatsDashboard } from '@/features/stats/stats-dashboard'

const season = (id: string, name: string) => ({
  id,
  name,
  start_date: '2026-09-01',
  end_date: '2027-08-31',
  is_active: true,
})
const current = season('s1', 'Saison 2026-2027')
const past = season('s0', 'Saison 2025-2026')

const stats = {
  season: current,
  competitors: { active: 4, disabled: 1 },
  competitions: { organized: 2, cancelled: 1 },
  participations: { total: 3, distinct_competitors: 2 },
  registrations: { confirmed: 6, cancelled: 2, total: 8 },
  fill_rate: { average_percent: 61.7, series_count: 3 },
  seasons_activity: [
    { season: current, competitions: 2, registrations: 8, participations: 3 },
    { season: past, competitions: 1, registrations: 2, participations: 2 },
  ],
}

function json(status: number, body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function renderUi() {
  render(
    <QueryClientProvider
      client={
        new QueryClient({ defaultOptions: { queries: { retry: false } } })
      }
    >
      <StatsDashboard />
    </QueryClientProvider>,
  )
}

describe('StatsDashboard', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('shows the indicators and reloads when the season changes', async () => {
    const user = userEvent.setup()
    const fetchMock = vi.fn<typeof fetch>((input) =>
      String(input).includes('season=s0')
        ? json(200, {
            data: {
              ...stats,
              season: past,
              fill_rate: { average_percent: null, series_count: 0 },
            },
          })
        : json(200, { data: stats }),
    )
    vi.stubGlobal('fetch', fetchMock)
    renderUi()

    expect(await screen.findByText('61,7 %')).toBeInTheDocument()
    expect(screen.getByText('Compétiteurs actifs')).toBeInTheDocument()
    expect(screen.getByText('4')).toBeInTheDocument()
    expect(
      screen.getByRole('table', { name: /par saison/i }),
    ).toBeInTheDocument()

    await user.selectOptions(screen.getByLabelText('Saison'), 's0')
    await waitFor(() =>
      expect(fetchMock).toHaveBeenCalledWith(
        expect.stringContaining('/stats?season=s0'),
        expect.anything(),
      ),
    )
    expect(await screen.findByText('—')).toBeInTheDocument()
  })

  it('invites to pick a season when none is current', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json(200, {
          data: {
            ...stats,
            season: null,
            fill_rate: { average_percent: null, series_count: 0 },
          },
        }),
      ),
    )
    renderUi()

    expect(
      await screen.findByText(/aucune saison ne couvre/i),
    ).toBeInTheDocument()
  })

  it('shows an error message', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => json(500, { message: 'Erreur serveur.' })),
    )
    renderUi()

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Une erreur est survenue',
    )
  })

  it('shows an empty state without any data', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json(200, {
          data: {
            ...stats,
            season: null,
            competitors: { active: 0, disabled: 0 },
            seasons_activity: [],
          },
        }),
      ),
    )
    renderUi()

    expect(
      await screen.findByText(/aucune donnée statistique/i),
    ).toBeInTheDocument()
  })
})
