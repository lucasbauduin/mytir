import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { LoginForm } from '@/features/auth/login-form'
import { createQueryClient } from '@/lib/query-client'

const user = {
  id: '01a28a59-c868-75b2-9651-37c149c7d1be',
  first_name: 'Alice',
  last_name: 'Martin',
  email: 'alice@club.test',
  phone: null,
  license_number: null,
  birth_date: null,
  sex: null,
  role: 'SPORTS_MANAGEMENT',
  status: 'ACTIVE',
}

function renderForm(onSuccess = vi.fn()) {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <LoginForm onSuccess={onSuccess} />
    </QueryClientProvider>,
  )
  return onSuccess
}

async function fillAndSubmit() {
  const typing = userEvent.setup()
  await typing.type(screen.getByLabelText('Adresse e-mail'), 'alice@club.test')
  await typing.type(screen.getByLabelText('Mot de passe'), 'un-mot-de-passe')
  await typing.click(screen.getByRole('button', { name: 'Se connecter' }))
}

describe('LoginForm', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('valide les champs côté client sans appeler l’API', async () => {
    const fetchMock = vi.fn()
    vi.stubGlobal('fetch', fetchMock)
    renderForm()

    await userEvent.click(screen.getByRole('button', { name: 'Se connecter' }))

    expect(
      await screen.findByText('Saisissez votre adresse e-mail.'),
    ).toBeInTheDocument()
    expect(
      screen.getByText('Saisissez votre mot de passe.'),
    ).toBeInTheDocument()
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('affiche l’état de chargement puis appelle onSuccess', async () => {
    let release: (response: Response) => void = () => undefined
    const fetchMock = vi.fn((url: string) =>
      url.endsWith('/auth/csrf-cookie')
        ? Promise.resolve(new Response(null, { status: 204 }))
        : new Promise<Response>((resolve) => {
            release = resolve
          }),
    )
    vi.stubGlobal('fetch', fetchMock)
    const onSuccess = renderForm()

    await fillAndSubmit()
    expect(
      await screen.findByRole('button', { name: 'Connexion en cours…' }),
    ).toBeDisabled()

    release(Response.json({ data: user }, { status: 200 }))
    await waitFor(() => expect(onSuccess).toHaveBeenCalled())
    expect(fetchMock).toHaveBeenCalledWith(
      '/api/v1/auth/login',
      expect.objectContaining({ method: 'POST' }),
    )
  })

  it('affiche un message générique pour des identifiants refusés', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn((url: string) =>
        Promise.resolve(
          url.endsWith('/auth/csrf-cookie')
            ? new Response(null, { status: 204 })
            : Response.json(
                {
                  message: 'Identifiants incorrects.',
                  errors: { email: ['Identifiants incorrects.'] },
                },
                { status: 422 },
              ),
        ),
      ),
    )
    renderForm()

    await fillAndSubmit()

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Identifiants incorrects.',
    )
  })

  it('indique le délai d’attente en cas de limitation', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn((url: string) =>
        Promise.resolve(
          url.endsWith('/auth/csrf-cookie')
            ? new Response(null, { status: 204 })
            : Response.json(
                { message: 'Trop de tentatives.', retry_after: 300 },
                { status: 429 },
              ),
        ),
      ),
    )
    renderForm()

    await fillAndSubmit()

    expect(await screen.findByRole('alert')).toHaveTextContent('5 minutes')
  })
})
