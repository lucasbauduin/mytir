import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { ProtectedRoute } from '@/features/auth/protected-route'
import { createQueryClient } from '@/lib/query-client'

function renderRoutes() {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <MemoryRouter initialEntries={['/prive']}>
        <Routes>
          <Route path="/connexion" element={<p>Page de connexion</p>} />
          <Route element={<ProtectedRoute />}>
            <Route path="/prive" element={<p>Contenu privé</p>} />
          </Route>
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('ProtectedRoute', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('redirige vers la connexion quand l’API répond 401', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(() =>
        Promise.resolve(
          Response.json({ message: 'Unauthenticated.' }, { status: 401 }),
        ),
      ),
    )
    renderRoutes()

    expect(await screen.findByText('Page de connexion')).toBeInTheDocument()
  })

  it('affiche le contenu quand la session est valide', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(() =>
        Promise.resolve(
          Response.json({
            data: {
              id: 'x',
              first_name: 'A',
              last_name: 'B',
              email: 'a@b.test',
              phone: null,
              license_number: null,
              birth_date: null,
              sex: null,
              role: 'COMPETITOR',
              status: 'ACTIVE',
            },
          }),
        ),
      ),
    )
    renderRoutes()

    expect(await screen.findByText('Contenu privé')).toBeInTheDocument()
  })

  it('propose de réessayer quand l’API est injoignable', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(() => Promise.reject(new TypeError('Network error'))),
    )
    renderRoutes()

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Impossible de vérifier votre session.',
    )
  })
})
