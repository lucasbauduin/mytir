import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { createQueryClient } from '@/lib/query-client'
import { HomePage } from '@/pages/home-page'

function renderPage() {
  return render(
    <QueryClientProvider client={createQueryClient()}>
      <HomePage />
    </QueryClientProvider>,
  )
}

function mockFetch(response: Promise<Response>) {
  vi.stubGlobal(
    'fetch',
    vi.fn(() => response),
  )
}

describe('HomePage', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('affiche l’état de chargement puis le succès', async () => {
    mockFetch(
      Promise.resolve(
        Response.json({ status: 'ok', database: 'up' }, { status: 200 }),
      ),
    )
    renderPage()

    expect(screen.getByRole('heading', { name: 'MyTir' })).toBeInTheDocument()
    expect(
      screen.getByText(/Vérification de l’API en cours/),
    ).toBeInTheDocument()
    expect(await screen.findByText('opérationnelle')).toBeInTheDocument()
    expect(screen.getByText('connectée')).toBeInTheDocument()
    expect(fetch).toHaveBeenCalledWith('/api/v1/health', expect.anything())
  })

  it('affiche une erreur quand l’API est inaccessible', async () => {
    mockFetch(Promise.reject(new TypeError('Network error')))
    renderPage()

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'L’API est inaccessible',
    )
    expect(
      screen.getByRole('button', { name: 'Réessayer' }),
    ).toBeInTheDocument()
  })

  it('affiche une erreur quand l’API répond 503', async () => {
    mockFetch(
      Promise.resolve(
        Response.json(
          { status: 'degraded', database: 'down' },
          { status: 503 },
        ),
      ),
    )
    renderPage()

    expect(await screen.findByRole('alert')).toHaveTextContent('503')
  })
})
