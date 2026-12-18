import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { createQueryClient } from '@/lib/query-client'
import { UserEditForm } from '@/features/users/user-edit-form'
import { UserList } from '@/features/users/user-list'
import { UserStatusActions } from '@/features/users/user-status-actions'

const account = {
  id: 'u1',
  first_name: 'Alice',
  last_name: 'Durand',
  email: 'alice@example.test',
  phone: null,
  license_number: '123',
  birth_date: '1990-05-04',
  sex: 'F' as const,
  role: 'COMPETITOR' as const,
  status: 'ACTIVE' as const,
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

describe('gestion des comptes', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('liste les comptes et affiche l’état vide', async () => {
    stubApi((_, path) =>
      path.includes('q=zzz')
        ? json(200, {
            data: [],
            meta: { current_page: 1, last_page: 1, total: 0 },
          })
        : json(200, {
            data: [account],
            meta: { current_page: 1, last_page: 1, total: 1 },
          }),
    )
    renderUi(<UserList />)
    const user = userEvent.setup()

    expect(await screen.findByText(/Durand Alice/)).toBeInTheDocument()
    await user.type(screen.getByLabelText('Rechercher'), 'zzz')
    expect(
      await screen.findByText('Aucun compte ne correspond à la recherche.'),
    ).toBeInTheDocument()
  })

  it('exige la licence d’un compétiteur sans appeler l’API', async () => {
    const fetchMock = stubApi(() => json(200, { data: account }))
    renderUi(<UserEditForm user={account} />)
    const user = userEvent.setup()

    await user.clear(screen.getByLabelText(/Numéro de licence/))
    await user.click(screen.getByRole('button', { name: 'Enregistrer' }))

    expect(
      await screen.findByText(
        'Le numéro de licence est obligatoire pour un compétiteur.',
      ),
    ).toBeInTheDocument()
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('désactive un compte après confirmation et affiche l’erreur serveur', async () => {
    const fetchMock = stubApi(() =>
      json(422, {
        message: 'x',
        errors: { status: ['Il doit rester au moins un gestionnaire actif.'] },
      }),
    )
    renderUi(<UserStatusActions user={account} />)
    const user = userEvent.setup()

    await user.click(
      screen.getByRole('button', { name: 'Désactiver le compte' }),
    )
    expect(fetchMock).not.toHaveBeenCalled()
    await user.click(
      screen.getByRole('button', { name: 'Confirmer la désactivation' }),
    )

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Il doit rester au moins un gestionnaire actif.',
    )
    await waitFor(() =>
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/users/u1/deactivate',
        expect.objectContaining({ method: 'POST' }),
      ),
    )
  })

  it('propose la réactivation d’un compte désactivé', () => {
    stubApi(() => json(200, { data: account }))
    renderUi(<UserStatusActions user={{ ...account, status: 'DISABLED' }} />)
    expect(
      screen.getByRole('button', { name: 'Réactiver le compte' }),
    ).toBeInTheDocument()
  })
})
