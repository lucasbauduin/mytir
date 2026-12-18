import { Link, useSearchParams } from 'react-router'

import { ActivationForm } from '@/features/account/activation-form'
import { PublicPage } from '@/pages/public-page'

export function ActivationPage() {
  const token = useSearchParams()[0].get('token')

  return (
    <PublicPage title="Activation du compte">
      {token ? (
        <ActivationForm token={token} />
      ) : (
        <p role="alert" className="text-destructive text-sm">
          Lien d’activation incomplet. Utilisez le lien reçu par e-mail ou
          demandez une nouvelle invitation à la gestion sportive.{' '}
          <Link to="/connexion" className="underline">
            Retour à la connexion
          </Link>
        </p>
      )}
    </PublicPage>
  )
}
