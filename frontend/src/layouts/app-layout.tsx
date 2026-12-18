import { useState } from 'react'
import { Link, Outlet } from 'react-router'

import { Button } from '@/components/ui/button'
import { NotificationBell } from '@/features/notifications/notification-bell'
import { useCurrentUser, useLogout } from '@/features/auth/use-auth'

export function AppLayout() {
  const { data: user } = useCurrentUser()
  const logout = useLogout()
  const [open, setOpen] = useState(false)

  const links: { to: string; label: string }[] = [
    { to: '/tableau-de-bord', label: 'Mon tableau de bord' },
    { to: '/competitions', label: 'Compétitions' },
    { to: '/actualites', label: 'Actualités' },
    { to: '/mon-historique', label: 'Mon historique' },
    ...(user?.role === 'COMPETITOR'
      ? [{ to: '/mes-inscriptions', label: 'Mes inscriptions' }]
      : []),
    ...(user?.role === 'SPORTS_MANAGEMENT'
      ? [
          { to: '/statistiques', label: 'Tableau de bord' },
          { to: '/inscriptions', label: 'Inscriptions' },
          { to: '/comptes', label: 'Comptes' },
          { to: '/saisons', label: 'Saisons' },
          { to: '/disciplines', label: 'Disciplines' },
          { to: '/stands', label: 'Stands' },
          { to: '/parametres-club', label: 'Paramètres du club' },
          { to: '/journal-emails', label: 'Journal des e-mails' },
          { to: '/journal-audit', label: "Journal d'audit" },
          { to: '/invitations', label: 'Inviter un utilisateur' },
        ]
      : []),
  ]
  const linkClass = 'flex min-h-11 items-center underline md:min-h-0'

  return (
    <>
      <header
        className="bg-card border-b"
        onKeyDown={(event) => event.key === 'Escape' && setOpen(false)}
      >
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2 text-sm">
          <Link to="/profil" className={linkClass}>
            {user ? `${user.first_name} ${user.last_name}` : 'Mon profil'}
          </Link>
          <div className="flex items-center gap-4">
            <NotificationBell />
            <Button
              variant="outline"
              size="sm"
              className="md:hidden"
              aria-expanded={open}
              aria-controls="main-nav"
              onClick={() => setOpen((value) => !value)}
            >
              Menu
            </Button>
          </div>
          <nav
            id="main-nav"
            aria-label="Navigation principale"
            onClick={() => setOpen(false)}
            className={
              (open ? 'flex' : 'hidden') +
              ' w-full flex-col gap-x-4 gap-y-1 md:flex md:w-auto md:flex-row md:flex-wrap md:items-center'
            }
          >
            {links.map((link) => (
              <Link key={link.to} to={link.to} className={linkClass}>
                {link.label}
              </Link>
            ))}
            <Button
              variant="outline"
              size="sm"
              onClick={() => logout.mutate()}
              disabled={logout.isPending}
              className="self-start"
            >
              Se déconnecter
            </Button>
          </nav>
        </div>
      </header>
      <Outlet />
    </>
  )
}
