import { Link } from 'react-router'

import { ForgotPasswordForm } from '@/features/account/forgot-password-form'
import { PublicPage } from '@/pages/public-page'

export function ForgotPasswordPage() {
  return (
    <PublicPage title="Mot de passe oublié">
      <ForgotPasswordForm />
      <p className="mt-4 text-sm">
        <Link to="/connexion" className="underline">
          Retour à la connexion
        </Link>
      </p>
    </PublicPage>
  )
}
