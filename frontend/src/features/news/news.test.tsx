import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { NewsActions } from '@/features/news/news-actions'
import { NewsForm } from '@/features/news/news-form'
import { NewsList } from '@/features/news/news-list'
import type { News } from '@/features/news/schemas'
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

const draft: News = {
  id: 'n1',
  title: 'Titre',
  content: 'Contenu',
  status: 'DRAFT',
  published_at: null,
  can_publish: true,
  can_delete: true,
}

describe('actualités', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('affiche l’état vide pour un compétiteur', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(() => json(200, { data: [] })),
    )
    renderUi(<NewsList manager={false} />)
    expect(
      await screen.findByText('Aucune actualité pour le moment.'),
    ).toBeInTheDocument()
    expect(screen.queryByLabelText('Statut')).not.toBeInTheDocument()
  })

  it('exige une confirmation avant de publier', async () => {
    const user = userEvent.setup()
    const fetchMock = vi.fn<typeof fetch>((input) => {
      if (String(input).includes('csrf-cookie'))
        return Promise.resolve(new Response(null, { status: 204 }))
      return json(200, { data: { ...draft, status: 'PUBLISHED' } })
    })
    vi.stubGlobal('fetch', fetchMock)
    renderUi(<NewsActions news={draft} />)

    await user.click(screen.getByRole('button', { name: 'Publier' }))
    expect(screen.getByText(/première publication/)).toBeInTheDocument()
    expect(fetchMock).not.toHaveBeenCalled()
    await user.click(screen.getByRole('button', { name: 'Confirmer' }))
    await vi.waitFor(() =>
      expect(
        fetchMock.mock.calls.some(([url]) =>
          String(url).endsWith('/news/n1/publish'),
        ),
      ).toBe(true),
    )
  })

  it('valide le formulaire côté client', async () => {
    const user = userEvent.setup()
    const fetchMock = vi.fn<typeof fetch>(() => json(200, {}))
    vi.stubGlobal('fetch', fetchMock)
    renderUi(<NewsForm />)

    await user.click(screen.getByRole('button', { name: 'Créer l’actualité' }))
    expect(
      await screen.findByText('Le titre est obligatoire.'),
    ).toBeInTheDocument()
    expect(screen.getByText('Le contenu est obligatoire.')).toBeInTheDocument()
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('affiche un message français pour une suppression refusée', async () => {
    const user = userEvent.setup()
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>((input) =>
        String(input).includes('csrf-cookie')
          ? Promise.resolve(new Response(null, { status: 204 }))
          : json(422, { message: 'x', code: 'NEWS_DELETE_NOT_ALLOWED' }),
      ),
    )
    renderUi(<NewsActions news={draft} />)
    await user.click(
      screen.getByRole('button', { name: 'Supprimer le brouillon' }),
    )
    await user.click(screen.getByRole('button', { name: 'Confirmer' }))
    expect(
      await screen.findByText(
        'Seul un brouillon jamais publié peut être supprimé.',
      ),
    ).toBeInTheDocument()
  })
})
