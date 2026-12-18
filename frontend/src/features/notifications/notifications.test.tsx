import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { EmailLogList } from '@/features/email-logs/email-log-list'
import { NotificationBell } from '@/features/notifications/notification-bell'
import { NotificationList } from '@/features/notifications/notification-list'
import { createQueryClient } from '@/lib/query-client'

function json(status: number, body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function renderUi(ui: React.ReactNode) {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
}

const meta = { current_page: 1, last_page: 1, total: 1 }

describe('notifications et journal des e-mails', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('affiche le compteur de non lues dans la cloche', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(() => json(200, { data: { count: 3 } })),
    )
    renderUi(<NotificationBell />)
    expect(
      await screen.findByLabelText('Notifications, 3 non lues'),
    ).toBeInTheDocument()
  })

  it('marque une notification comme lue uniquement sur action explicite', async () => {
    const user = userEvent.setup()
    const item = {
      id: 'n1',
      type: 'X',
      title: 'Titre',
      message: 'Message',
      link: null,
      read_at: null,
      created_at: '2026-12-22T10:00:00+00:00',
    }
    const fetchMock = vi.fn<typeof fetch>((input, init) => {
      const url = String(input)
      if (url.includes('csrf-cookie'))
        return Promise.resolve(new Response(null, { status: 204 }))
      if (init?.method === 'POST')
        return json(200, { data: { ...item, read_at: 'now' } })
      return json(200, { data: [item], meta })
    })
    vi.stubGlobal('fetch', fetchMock)
    renderUi(<NotificationList />)

    await screen.findByText('Titre')
    expect(
      fetchMock.mock.calls.some(([, init]) => init?.method === 'POST'),
    ).toBe(false)
    await user.click(screen.getByRole('button', { name: 'Marquer comme lue' }))
    await waitFor(() =>
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/notifications/n1/read',
        expect.objectContaining({ method: 'POST' }),
      ),
    )
  })

  it('propose la relance uniquement pour un e-mail en échec', async () => {
    const base = {
      recipient: 'a@example.test',
      subject: 'Sujet',
      type: 'INVITATION',
      error_message: null,
      attempt_count: 1,
      sent_at: null,
      created_at: '2026-12-22T10:00:00+00:00',
    }
    vi.stubGlobal(
      'fetch',
      vi.fn(() =>
        json(200, {
          data: [
            { ...base, id: 'a', status: 'FAILED', error_message: 'smtp' },
            { ...base, id: 'b', status: 'SENT' },
          ],
          meta,
        }),
      ),
    )
    renderUi(<EmailLogList />)
    await screen.findAllByText('a@example.test')
    expect(screen.getAllByRole('button', { name: 'Relancer' })).toHaveLength(1)
  })
})
