import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { ActivationForm } from '@/features/account/activation-form'
import { ForgotPasswordForm } from '@/features/account/forgot-password-form'
import { InviteUserForm } from '@/features/account/invite-user-form'
import { ResetPasswordForm } from '@/features/account/reset-password-form'
import { createQueryClient } from '@/lib/query-client'

const createdUser = {
  id: '01a28a59-c868-75b2-9651-37c149c7d1be',
  first_name: 'Alice',
  last_name: 'Durand',
  email: 'alice@club.test',
  phone: null,
  license_number: null,
  birth_date: null,
  sex: null,
  role: 'COMPETITOR',
  status: 'INVITED',
}

function json(status: number, body: unknown) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

function stubFetch(status: number, body: unknown) {
  const fetchMock = vi.fn<typeof fetch>((input) =>
    String(input).includes('csrf-cookie')
      ? Promise.resolve(new Response(null, { status: 204 }))
      : json(status, body),
  )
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

const typing = () => userEvent.setup()

describe('formulaires de compte', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('activation : refuse un mot de passe court ou non confirmé sans appeler l’API', async () => {
    const fetchMock = stubFetch(200, {})
    renderUi(<ActivationForm token="abc" />)
    const user = typing()

    await user.type(screen.getByLabelText(/^Mot de passe/), 'court')
    await user.type(screen.getByLabelText('Confirmer le mot de passe'), 'autre')
    await user.click(screen.getByRole('button', { name: 'Activer mon compte' }))

    expect(
      await screen.findByText(/au moins 12 caractères/),
    ).toBeInTheDocument()
    expect(screen.getByText(/ne correspondent pas/)).toBeInTheDocument()
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('activation : envoie le jeton et affiche le succès', async () => {
    const fetchMock = stubFetch(200, {
      data: { ...createdUser, status: 'ACTIVE' },
    })
    renderUi(<ActivationForm token="abc" />)
    const user = typing()

    await user.type(
      screen.getByLabelText(/^Mot de passe/),
      'un-mot-de-passe-long',
    )
    await user.type(
      screen.getByLabelText('Confirmer le mot de passe'),
      'un-mot-de-passe-long',
    )
    await user.click(screen.getByRole('button', { name: 'Activer mon compte' }))

    expect(await screen.findByRole('status')).toHaveTextContent(
      'Votre compte est activé',
    )
    const call = fetchMock.mock.calls.find(([url]) =>
      String(url).endsWith('/auth/activate'),
    )
    expect(JSON.parse(String(call?.[1]?.body))).toMatchObject({
      token: 'abc',
      password: 'un-mot-de-passe-long',
    })
  })

  it('activation : affiche le message explicite d’un jeton expiré', async () => {
    stubFetch(422, {
      message: 'Ce lien d’activation a expiré.',
      code: 'INVITATION_EXPIRED',
    })
    renderUi(<ActivationForm token="abc" />)
    const user = typing()

    await user.type(
      screen.getByLabelText(/^Mot de passe/),
      'un-mot-de-passe-long',
    )
    await user.type(
      screen.getByLabelText('Confirmer le mot de passe'),
      'un-mot-de-passe-long',
    )
    await user.click(screen.getByRole('button', { name: 'Activer mon compte' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('a expiré')
  })

  it('mot de passe oublié : affiche la réponse neutre', async () => {
    stubFetch(202, {
      message: 'Si un compte actif correspond, un e-mail est envoyé.',
    })
    renderUi(<ForgotPasswordForm />)
    const user = typing()

    await user.type(screen.getByLabelText('Adresse e-mail'), 'alice@club.test')
    await user.click(screen.getByRole('button', { name: 'Recevoir un lien' }))

    expect(await screen.findByRole('status')).toHaveTextContent(
      'Si un compte actif',
    )
  })

  it('réinitialisation : affiche l’erreur du lien invalide', async () => {
    stubFetch(422, {
      message: 'Ce lien de réinitialisation est invalide ou a expiré.',
      code: 'RESET_INVALID',
    })
    renderUi(<ResetPasswordForm token="abc" email="alice@club.test" />)
    const user = typing()

    await user.type(
      screen.getByLabelText(/^Nouveau mot de passe/),
      'un-mot-de-passe-long',
    )
    await user.type(
      screen.getByLabelText('Confirmer le mot de passe'),
      'un-mot-de-passe-long',
    )
    await user.click(
      screen.getByRole('button', { name: 'Enregistrer le mot de passe' }),
    )

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'invalide ou a expiré',
    )
  })

  it('invitation : exige licence, naissance et sexe pour un compétiteur uniquement', async () => {
    const fetchMock = stubFetch(201, { data: createdUser })
    renderUi(<InviteUserForm />)
    const user = typing()

    await user.type(screen.getByLabelText('Prénom'), 'Alice')
    await user.type(screen.getByLabelText('Nom'), 'Durand')
    await user.type(screen.getByLabelText('Adresse e-mail'), 'alice@club.test')
    await user.click(
      screen.getByRole('button', { name: /Envoyer l’invitation/ }),
    )

    expect(
      await screen.findByText(/licence est obligatoire/),
    ).toBeInTheDocument()
    expect(fetchMock).not.toHaveBeenCalled()

    await user.selectOptions(screen.getByLabelText('Rôle'), 'SPORTS_MANAGEMENT')
    await user.click(
      screen.getByRole('button', { name: /Envoyer l’invitation/ }),
    )

    await waitFor(() =>
      expect(screen.getByRole('status')).toHaveTextContent('alice@club.test'),
    )
  })
})
