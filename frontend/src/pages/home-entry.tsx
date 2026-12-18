import { Navigate } from 'react-router'

import { useCurrentUser } from '@/features/auth/use-auth'
import { HomePage } from '@/pages/home-page'

/** Accueil : le tableau de bord pour un compétiteur, inchangé pour la gestion sportive. */
export function HomeEntry() {
  const { data: user } = useCurrentUser()

  if (user?.role === 'COMPETITOR') {
    return <Navigate to="/tableau-de-bord" replace />
  }

  return <HomePage />
}
