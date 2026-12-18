import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { ChangePasswordForm } from '@/features/profile/change-password-form'
import { EmailChangeForm } from '@/features/profile/email-change-form'
import { SessionsList } from '@/features/profile/sessions-list'
import { createQueryClient } from '@/lib/query-client'

function json(status: number, body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function stubApi(handler: (method: string, path: string) => Promise<Response>) {
  const fetchMock = vi.fn<typeof fetch>((input, init) => {
    const path = String(input)
    if (path.includes('csrf-cookie')) {
      return Promise.resolve(new Response(null, { status: 204 }))
    }
    return handler(init?.method ?? 'GET', path)
  })
  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

function renderUi(ui: React.ReactElement) {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('profil et sessions', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('mot de passe : refuse une confirmation différente sans appeler l’API', async () => {
    const fetchMock = stubApi(() => json(200, {}))
    renderUi(<ChangePasswordForm />)
    const user = userEvent.setup()

    await user.type(screen.getByLabelText('Mot de passe actuel'), 'ancien')
    await user.type(
      screen.getByLabelText('Nouveau mot de passe'),
      'un-mot-de-passe-long',
    )
    await user.type(
      screen.getByLabelText('Confirmation du nouveau mot de passe'),
      'autre-chose-de-long',
    )
    await user.click(
      screen.getByRole('button', { name: 'Changer le mot de passe' }),
    )

    expect(
      await screen.findByText('Les mots de passe ne correspondent pas.'),
    ).toBeInTheDocument()
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('e-mail : demande la réauthentification puis relance la demande', async () => {
    let emailCalls = 0
    const fetchMock = stubApi((_method, path) => {
      if (path.endsWith('/me/email-change')) {
        emailCalls += 1
        return emailCalls === 1
          ? json(403, { message: 'Réauth.', code: 'REAUTH_REQUIRED' })
          : json(202, { message: 'Un e-mail de validation a été envoyé.' })
      }
      return Promise.resolve(new Response(null, { status: 204 }))
    })
    renderUi(<EmailChangeForm />)
    const user = userEvent.setup()

    await user.type(
      screen.getByLabelText('Nouvelle adresse e-mail'),
      'nouveau@club.test',
    )
    await user.click(
      screen.getByRole('button', { name: 'Changer d’adresse e-mail' }),
    )

    await user.type(await screen.findByLabelText('Mot de passe'), 'secret')
    await user.click(screen.getByRole('button', { name: 'Confirmer' }))

    expect(
      await screen.findByText('Un e-mail de validation a été envoyé.'),
    ).toBeInTheDocument()
    expect(emailCalls).toBe(2)
    expect(
      fetchMock.mock.calls.some(([url]) =>
        String(url).endsWith('/auth/reauthenticate'),
      ),
    ).toBe(true)
  })

  it('sessions : ne propose pas de révoquer la session actuelle', async () => {
    stubApi(() =>
      json(200, {
        data: [
          {
            id: 'a'.repeat(40),
            current: true,
            ip_address: '10.0.0.1',
            device_label: 'Firefox sur Linux',
            last_activity_at: '2026-12-01T10:00:00+00:00',
          },
          {
            id: 'b'.repeat(40),
            current: false,
            ip_address: '10.0.0.2',
            device_label: 'Safari sur iOS',
            last_activity_at: '2026-12-01T09:00:00+00:00',
          },
        ],
      }),
    )
    renderUi(<SessionsList />)

    await waitFor(() =>
      expect(screen.getByText(/session actuelle/)).toBeInTheDocument(),
    )
    expect(screen.getAllByRole('button', { name: 'Révoquer' })).toHaveLength(1)
  })
})
