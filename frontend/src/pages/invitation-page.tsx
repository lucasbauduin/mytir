import { Link } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { InviteUserForm } from '@/features/account/invite-user-form'
import { useCurrentUser } from '@/features/auth/use-auth'

/** L'accès est contrôlé côté serveur ; ce garde-fou n'évite que l'affichage d'un formulaire inutile. */
export function InvitationPage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex min-h-screen max-w-2xl flex-col gap-6 px-4 py-12">
      <header>
        <h1 className="text-3xl font-bold">Inviter un utilisateur</h1>
        <Link to="/" className="text-sm underline">
          Retour à l’accueil
        </Link>
      </header>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <Card>
          <CardTitle>Nouvelle invitation</CardTitle>
          <CardContent>
            <InviteUserForm />
          </CardContent>
        </Card>
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
