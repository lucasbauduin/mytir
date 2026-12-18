import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { useCurrentUser } from '@/features/auth/use-auth'
import { UserList } from '@/features/users/user-list'

/** L'accès est contrôlé côté serveur ; ce garde-fou n'évite que l'affichage d'une page inutile. */
export function UsersPage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Comptes</h1>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <Card>
          <CardTitle>Liste des comptes</CardTitle>
          <CardContent>
            <UserList />
          </CardContent>
        </Card>
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
