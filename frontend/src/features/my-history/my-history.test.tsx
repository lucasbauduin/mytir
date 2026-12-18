import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { MyHistoryList } from '@/features/my-history/my-history-list'
import { createQueryClient } from '@/lib/query-client'

function json(body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status: 200,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

const event = {
  id: 'e1',
  type: 'REGISTRATION_CANCELLED',
  type_label: 'Inscription annulée',
  occurred_at: '2026-07-01T23:30:00+02:00',
  origin: 'SYSTEM',
  origin_label: 'Système',
  detail: 'Série annulée',
  competition_name: 'Championnat du club',
  discipline_name: 'Carabine 10 m',
  series_date: '2027-03-06',
  series_start_time: '09:00',
  series_end_time: '10:00',
  score: null,
}

function renderList() {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <MyHistoryList />
    </QueryClientProvider>,
  )
}

describe('mon historique', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('affiche date, heure, origine et contexte, et applique la période', async () => {
    const user = userEvent.setup()
    const fetchMock = vi.fn<typeof fetch>(() =>
      json({
        data: [event],
        meta: { current_page: 1, last_page: 1, total: 1 },
      }),
    )
    vi.stubGlobal('fetch', fetchMock)
    renderList()

    expect(await screen.findByText('Inscription annulée')).toBeInTheDocument()
    expect(
      screen.getByText(/01\/07\/2026.*23:30:00.*Système/),
    ).toBeInTheDocument()
    expect(
      screen.getByText(/Championnat du club · Carabine 10 m/),
    ).toBeInTheDocument()
    expect(screen.getByText('Série annulée')).toBeInTheDocument()

    await user.type(screen.getByLabelText('Du'), '2026-07-01')
    await user.click(screen.getByRole('button', { name: 'Filtrer' }))
    await vi.waitFor(() =>
      expect(String(fetchMock.mock.calls.at(-1)?.[0])).toContain(
        'from=2026-07-01',
      ),
    )
  })

  it("indique l'absence d'événement", async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }),
      ),
    )
    renderList()
    expect(
      await screen.findByText('Aucun événement dans votre historique.'),
    ).toBeInTheDocument()
  })

  it("télécharge le PDF de l'historique complet et signale une erreur", async () => {
    const user = userEvent.setup()
    let exportCalls = 0
    const fetchMock = vi.fn<typeof fetch>((input) => {
      if (String(input).includes('/me/history/export')) {
        exportCalls += 1
        return exportCalls === 1
          ? Promise.resolve(
              new Response('%PDF-1.7', {
                status: 200,
                headers: { 'Content-Type': 'application/pdf' },
              }),
            )
          : json({ message: 'Too Many Attempts.' }).then(
              (r) => new Response(r.body, { status: 429 }),
            )
      }
      return json({
        data: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
      })
    })
    vi.stubGlobal('fetch', fetchMock)
    const createUrl = vi.fn(() => 'blob:pdf')
    const revokeUrl = vi.fn()
    vi.stubGlobal(
      'URL',
      Object.assign(URL, {
        createObjectURL: createUrl,
        revokeObjectURL: revokeUrl,
      }),
    )
    const click = vi
      .spyOn(HTMLAnchorElement.prototype, 'click')
      .mockImplementation(() => {})
    renderList()

    const button = await screen.findByRole('button', {
      name: /Télécharger mon historique complet/,
    })
    await user.click(button)
    await vi.waitFor(() => expect(click).toHaveBeenCalledTimes(1))
    expect(String(fetchMock.mock.calls.at(-1)?.[0])).toBe(
      '/api/v1/me/history/export',
    )
    expect(createUrl).toHaveBeenCalled()
    expect(revokeUrl).toHaveBeenCalledWith('blob:pdf')

    await user.click(button)
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Trop de tentatives',
    )
    click.mockRestore()
  })
})
