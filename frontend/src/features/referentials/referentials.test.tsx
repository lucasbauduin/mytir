import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { DisciplineManager } from '@/features/referentials/discipline-manager'
import { ShootingRangeManager } from '@/features/referentials/shooting-range-manager'
import { createQueryClient } from '@/lib/query-client'

const discipline = {
  id: 'd1',
  name: 'Carabine',
  description: null,
  is_active: false,
}
const range = {
  id: 'r1',
  name: 'Stand couvert',
  address: '1 rue du Tir',
  postal_code: '69000',
  city: 'Lyon',
  additional_info: null,
  is_active: true,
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
  const fetchMock = vi.fn<typeof fetch>((input, init) =>
    String(input).includes('csrf-cookie')
      ? Promise.resolve(new Response(null, { status: 204 }))
      : handler(init?.method ?? 'GET', String(input)),
  )
  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

function renderUi(ui: React.ReactElement) {
  render(
    <QueryClientProvider client={createQueryClient()}>
      {ui}
    </QueryClientProvider>,
  )
}

describe('disciplines et stands', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('signale une discipline inactive et propose de l’activer', async () => {
    const fetchMock = stubApi((method) =>
      method === 'POST'
        ? json(200, { data: { ...discipline, is_active: true } })
        : json(200, { data: [discipline] }),
    )
    renderUi(<DisciplineManager />)
    expect(await screen.findByText(/Carabine/)).toHaveTextContent('inactive')
    await userEvent.click(screen.getByRole('button', { name: 'Activer' }))
    await waitFor(() =>
      expect(
        fetchMock.mock.calls.some(
          ([url, init]) =>
            String(url).endsWith('/disciplines/d1/activate') &&
            init?.method === 'POST',
        ),
      ).toBe(true),
    )
  })

  it('valide les champs obligatoires d’un stand', async () => {
    stubApi(() => json(200, { data: [] }))
    renderUi(<ShootingRangeManager />)
    await userEvent.click(
      await screen.findByRole('button', { name: 'Ajouter le stand' }),
    )
    expect(await screen.findByText('Saisissez le nom.')).toBeInTheDocument()
    expect(screen.getByText('Saisissez l’adresse.')).toBeInTheDocument()
    expect(screen.getByText('Saisissez le code postal.')).toBeInTheDocument()
    expect(screen.getByText('Saisissez la ville.')).toBeInTheDocument()
  })

  it('propose de désactiver un stand actif', async () => {
    stubApi(() => json(200, { data: [range] }))
    renderUi(<ShootingRangeManager />)
    expect(await screen.findByText(/Stand couvert/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Désactiver' })).toBeEnabled()
  })
})
