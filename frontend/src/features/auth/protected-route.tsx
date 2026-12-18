import { Navigate, Outlet, useLocation } from 'react-router'

import { useCurrentUser } from '@/features/auth/use-auth'

/**
 * Confort de navigation uniquement : le frontend n'est pas une frontière de sécurité,
 * chaque endpoint privé est protégé côté serveur.
 */
export function ProtectedRoute() {
  const { data: user, isPending, isError, refetch } = useCurrentUser()
  const location = useLocation()

  if (isPending) {
    return (
      <p className="p-8 text-center text-sm" role="status">
        Chargement…
      </p>
    )
  }

  if (isError) {
    return (
      <div className="p-8 text-center text-sm" role="alert">
        <p>Impossible de vérifier votre session.</p>
        <button className="underline" onClick={() => void refetch()}>
          Réessayer
        </button>
      </div>
    )
  }

  if (!user) {
    return <Navigate to="/connexion" replace state={{ from: location }} />
  }

  return <Outlet />
}
