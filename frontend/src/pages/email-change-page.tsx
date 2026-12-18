import { useEffect } from 'react'
import { Link, useSearchParams } from 'react-router'

import { apiErrorMessage } from '@/features/account/api-error-message'
import { useConfirmEmailChange } from '@/features/profile/use-profile'
import { PublicPage } from '@/pages/public-page'

export function EmailChangePage() {
  const token = useSearchParams()[0].get('token')
  const { mutate, isPending, isSuccess, isError, data, error } =
    useConfirmEmailChange()

  useEffect(() => {
    if (token) mutate(token)
  }, [token, mutate])

  return (
    <PublicPage title="Changement d’adresse e-mail">
      {!token && (
        <p role="alert" className="text-destructive text-sm">
          Lien de validation incomplet.
        </p>
      )}
      {token && isPending && <p role="status">Validation en cours…</p>}
      {isSuccess && <p role="status">{data.message}</p>}
      {isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(error)}
        </p>
      )}
      <p className="mt-4 text-sm">
        <Link to="/connexion" className="underline">
          Aller à la connexion
        </Link>
      </p>
    </PublicPage>
  )
}
