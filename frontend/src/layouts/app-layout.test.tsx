import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { AppLayout } from '@/layouts/app-layout'
import { createQueryClient } from '@/lib/query-client'

function mockUser(role: 'COMPETITOR' | 'SPORTS_MANAGEMENT') {
  vi.stubGlobal(
    'fetch',
    vi.fn<typeof fetch>((input) =>
      Promise.resolve(
        Response.json(
          String(input).includes('/me')
            ? {
                data: {
                  id: 'u1',
                  first_name: 'Paul',
                  last_name: 'Abel',
                  email: 'p@example.test',
                  phone: null,
                  license_number: null,
                  birth_date: null,
                  sex: null,
                  role,
                  status: 'ACTIVE',
                },
              }
            : { data: { count: 0 } },
        ),
      ),
    ),
  )
  return render(
    <QueryClientProvider client={createQueryClient()}>
      <MemoryRouter>
        <AppLayout />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('AppLayout', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('replie et déplie le menu mobile avec aria-expanded', async () => {
    mockUser('COMPETITOR')
    const user = userEvent.setup()
    await screen.findByText('Paul Abel')
    const toggle = screen.getByRole('button', { name: 'Menu' })
    const nav = screen.getByRole('navigation', {
      name: 'Navigation principale',
    })
    expect(toggle).toHaveAttribute('aria-controls', nav.id)
    expect(toggle).toHaveAttribute('aria-expanded', 'false')
    expect(nav).toHaveClass('hidden')

    await user.click(toggle)
    expect(toggle).toHaveAttribute('aria-expanded', 'true')
    expect(nav).not.toHaveClass('hidden')

    await user.click(screen.getByRole('link', { name: 'Compétitions' }))
    expect(toggle).toHaveAttribute('aria-expanded', 'false')
  })

  it('ferme le menu avec Échap', async () => {
    mockUser('COMPETITOR')
    const user = userEvent.setup()
    await screen.findByText('Paul Abel')
    const toggle = screen.getByRole('button', { name: 'Menu' })
    await user.click(toggle)
    await user.keyboard('{Escape}')
    expect(toggle).toHaveAttribute('aria-expanded', 'false')
  })

  it('expose les liens selon le rôle sans les dupliquer', async () => {
    mockUser('SPORTS_MANAGEMENT')
    expect(
      await screen.findByRole('link', { name: "Journal d'audit" }),
    ).toBeVisible()
    expect(screen.getAllByRole('link', { name: 'Comptes' })).toHaveLength(1)
    expect(
      screen.queryByRole('link', { name: 'Mes inscriptions' }),
    ).not.toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Se déconnecter' }),
    ).toBeInTheDocument()
  })
})
