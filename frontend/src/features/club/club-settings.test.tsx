import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { ClubSettingsManager } from '@/features/club/club-settings-manager'
import { createQueryClient } from '@/lib/query-client'

const settings = {
  club_name: 'Club de tir',
  address: null,
  postal_code: null,
  city: null,
  contact_email: null,
  phone: null,
  updated_at: '2026-12-22T10:00:00+00:00',
}

function json(status: number, body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function stubApi(
  handler: (method: string, body?: string) => Promise<Response>,
) {
  const fetchMock = vi.fn<typeof fetch>((input, init) =>
    String(input).includes('csrf-cookie')
      ? Promise.resolve(new Response(null, { status: 204 }))
      : handler(init?.method ?? 'GET', init?.body as string | undefined),
  )
  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

function renderUi() {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <ClubSettingsManager />
    </QueryClientProvider>,
  )
}

describe('ClubSettingsManager', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('saves edited settings, sending empty optional fields as null', async () => {
    const user = userEvent.setup()
    const fetchMock = stubApi((method, body) =>
      json(200, {
        data:
          method === 'PATCH' ? { ...settings, ...JSON.parse(body!) } : settings,
      }),
    )
    renderUi()

    const name = await screen.findByLabelText('Nom du club')
    await user.clear(name)
    await user.type(name, 'Tir de Lyon')
    await user.type(screen.getByLabelText('E-mail de contact'), 'a@club.test')
    await user.click(screen.getByRole('button', { name: 'Enregistrer' }))

    expect(await screen.findByText('Paramètres enregistrés.')).toBeTruthy()
    const patch = fetchMock.mock.calls.find(
      ([, init]) => init?.method === 'PATCH',
    )!
    expect(JSON.parse(patch[1]!.body as string)).toEqual({
      club_name: 'Tir de Lyon',
      address: null,
      postal_code: null,
      city: null,
      contact_email: 'a@club.test',
      phone: null,
    })
  })

  it('validates the name and the e-mail before submitting', async () => {
    const user = userEvent.setup()
    const fetchMock = stubApi(() => json(200, { data: settings }))
    renderUi()

    await user.clear(await screen.findByLabelText('Nom du club'))
    await user.type(screen.getByLabelText('E-mail de contact'), 'invalide')
    await user.click(screen.getByRole('button', { name: 'Enregistrer' }))

    expect(await screen.findByText('Saisissez le nom du club.')).toBeTruthy()
    expect(
      screen.getByText('Saisissez une adresse e-mail valide.'),
    ).toBeTruthy()
    await waitFor(() =>
      expect(
        fetchMock.mock.calls.some(([, init]) => init?.method === 'PATCH'),
      ).toBe(false),
    )
  })

  it('shows the server error', async () => {
    const user = userEvent.setup()
    stubApi((method) =>
      method === 'PATCH'
        ? json(422, { message: 'Données invalides.', errors: {} })
        : json(200, { data: settings }),
    )
    renderUi()

    await user.click(await screen.findByRole('button', { name: 'Enregistrer' }))
    expect(await screen.findByRole('alert')).toBeTruthy()
  })
})
