import { Link, Outlet } from 'react-router'

import { Button } from '@/components/ui/button'
import { NotificationBell } from '@/features/notifications/notification-bell'
import { useCurrentUser, useLogout } from '@/features/auth/use-auth'

export function AppLayout() {
  const { data: user } = useCurrentUser()
  const logout = useLogout()

  return (
    <>
      <div className="bg-card border-b">
        <div className="mx-auto flex max-w-2xl items-center justify-between gap-4 px-4 py-2 text-sm">
          <Link to="/profil" className="underline">
            {user ? `${user.first_name} ${user.last_name}` : 'Mon profil'}
          </Link>
          <NotificationBell />
          <Link to="/tableau-de-bord" className="underline">
            Mon tableau de bord
          </Link>
          <Link to="/competitions" className="underline">
            Compétitions
          </Link>
          <Link to="/actualites" className="underline">
            Actualités
          </Link>
          <Link to="/mon-historique" className="underline">
            Mon historique
          </Link>
          {user?.role === 'COMPETITOR' && (
            <Link to="/mes-inscriptions" className="underline">
              Mes inscriptions
            </Link>
          )}
          {user?.role === 'SPORTS_MANAGEMENT' && (
            <>
              <Link to="/statistiques" className="underline">
                Tableau de bord
              </Link>
              <Link to="/inscriptions" className="underline">
                Inscriptions
              </Link>
              <Link to="/comptes" className="underline">
                Comptes
              </Link>
              <Link to="/saisons" className="underline">
                Saisons
              </Link>
              <Link to="/disciplines" className="underline">
                Disciplines
              </Link>
              <Link to="/stands" className="underline">
                Stands
              </Link>
              <Link to="/parametres-club" className="underline">
                Paramètres du club
              </Link>
              <Link to="/journal-emails" className="underline">
                Journal des e-mails
              </Link>
              <Link to="/journal-audit" className="underline">
                Journal d'audit
              </Link>
              <Link to="/invitations" className="underline">
                Inviter un utilisateur
              </Link>
            </>
          )}
          <Button
            variant="outline"
            size="sm"
            onClick={() => logout.mutate()}
            disabled={logout.isPending}
          >
            Se déconnecter
          </Button>
        </div>
      </div>
      <Outlet />
    </>
  )
}
