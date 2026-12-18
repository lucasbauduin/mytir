import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { AuditLogList } from '@/features/audit-logs/audit-log-list'
import { createQueryClient } from '@/lib/query-client'

function json(body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status: 200,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

const entry = {
  id: 'a1',
  actor: null,
  action: 'SERIES_CANCELLED',
  entity_type: 'series',
  entity_id: 's1',
  description: 'Série annulée',
  old_values: { is_cancelled: false },
  new_values: { is_cancelled: true },
  created_at: '2026-07-01T23:30:00+02:00',
}

describe("journal d'audit", () => {
  afterEach(() => vi.unstubAllGlobals())

  it('affiche date, heure et acteur système, le détail et applique les filtres', async () => {
    const user = userEvent.setup()
    const fetchMock = vi.fn<typeof fetch>((input) => {
      const url = String(input)
      if (url.includes('/audit-logs/actions'))
        return json({ data: ['SERIES_CANCELLED'] })
      return json({
        data: [entry],
        meta: { current_page: 1, last_page: 1, total: 1 },
      })
    })
    vi.stubGlobal('fetch', fetchMock)
    render(
      <QueryClientProvider client={createQueryClient()}>
        <MemoryRouter>
          <AuditLogList />
        </MemoryRouter>
      </QueryClientProvider>,
    )

    expect(await screen.findByText('Système')).toBeInTheDocument()
    expect(screen.getByText(/01\/07\/2026.*23:30:00/)).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Détail' }))
    expect(screen.getByText('Anciennes valeurs')).toBeInTheDocument()
    expect(screen.getByText(/"is_cancelled": true/)).toBeInTheDocument()

    await user.type(screen.getByLabelText('Type de cible'), 'series')
    await user.click(screen.getByRole('button', { name: 'Filtrer' }))
    await waitFor(() =>
      expect(
        fetchMock.mock.calls.some(([url]) =>
          String(url).includes('entity_type=series'),
        ),
      ).toBe(true),
    )
  })
})
