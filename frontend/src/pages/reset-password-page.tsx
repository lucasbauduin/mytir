import { Link, useSearchParams } from 'react-router'

import { ResetPasswordForm } from '@/features/account/reset-password-form'
import { PublicPage } from '@/pages/public-page'

export function ResetPasswordPage() {
  const params = useSearchParams()[0]
  const token = params.get('token')

  return (
    <PublicPage title="Nouveau mot de passe">
      {token ? (
        <ResetPasswordForm token={token} email={params.get('email') ?? ''} />
      ) : (
        <p role="alert" className="text-destructive text-sm">
          Lien de réinitialisation incomplet.{' '}
          <Link to="/mot-de-passe-oublie" className="underline">
            Demander un nouveau lien
          </Link>
        </p>
      )}
    </PublicPage>
  )
}
