import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { ExportRegistrations } from '@/features/registrations/export-registrations'
import { createQueryClient } from '@/lib/query-client'

const filters = {
  competition_id: 'c1',
  discipline_id: '',
  series_id: '',
  last_name: ' Dupont ',
  first_name: '',
  page: 3,
}

describe('export des inscriptions', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it('télécharge selon les filtres courants puis signale une erreur', async () => {
    const user = userEvent.setup()
    let calls = 0
    const fetchMock = vi.fn<typeof fetch>(() => {
      calls += 1
      return Promise.resolve(
        calls === 1
          ? new Response('a;b', { status: 200 })
          : new Response(JSON.stringify({ message: 'Too Many Attempts.' }), {
              status: 429,
              headers: { 'Content-Type': 'application/json' },
            }),
      )
    })
    vi.stubGlobal('fetch', fetchMock)
    const revokeUrl = vi.fn()
    vi.stubGlobal(
      'URL',
      Object.assign(URL, {
        createObjectURL: vi.fn(() => 'blob:csv'),
        revokeObjectURL: revokeUrl,
      }),
    )
    const click = vi
      .spyOn(HTMLAnchorElement.prototype, 'click')
      .mockImplementation(() => {})
    render(
      <QueryClientProvider client={createQueryClient()}>
        <ExportRegistrations filters={filters} />
      </QueryClientProvider>,
    )

    await user.click(screen.getByLabelText('Inclure les inscriptions annulées'))
    await user.click(screen.getByRole('button', { name: 'Exporter en CSV' }))

    await vi.waitFor(() => expect(click).toHaveBeenCalledTimes(1))
    expect(String(fetchMock.mock.calls[0]?.[0])).toBe(
      '/api/v1/registrations/export?format=csv&competition_id=c1&last_name=Dupont&include_cancelled=1',
    )
    expect(revokeUrl).toHaveBeenCalledWith('blob:csv')
    expect(await screen.findByRole('status')).toHaveTextContent(
      'Export CSV téléchargé',
    )

    await user.click(screen.getByRole('button', { name: 'Exporter en XLSX' }))
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Trop de tentatives',
    )
    expect(String(fetchMock.mock.calls[1]?.[0])).toContain('format=xlsx')
  })
})
