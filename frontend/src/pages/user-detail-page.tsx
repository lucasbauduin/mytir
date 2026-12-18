import { Link, useParams } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { useCurrentUser } from '@/features/auth/use-auth'
import { CategoryDisplay } from '@/features/seasons/category-display'
import { UserEditForm } from '@/features/users/user-edit-form'
import { UserStatusActions } from '@/features/users/user-status-actions'
import { useManagedUser } from '@/features/users/use-users'

function UserDetail({ id }: { id: string }) {
  const account = useManagedUser(id)

  if (account.isPending) return <p role="status">Chargement…</p>
  if (account.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(account.error)}
      </p>
    )
  }

  return (
    <>
      <Card>
        <CardTitle>
          {account.data.first_name} {account.data.last_name}
        </CardTitle>
        <CardContent>
          <CategoryDisplay category={account.data.category} />
          <UserStatusActions user={account.data} />
        </CardContent>
      </Card>
      <Card>
        <CardTitle>Données du compte</CardTitle>
        <CardContent>
          <UserEditForm
            key={JSON.stringify(account.data)}
            user={account.data}
          />
        </CardContent>
      </Card>
    </>
  )
}

export function UserDetailPage() {
  const { id = '' } = useParams()
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <header>
        <h1 className="text-3xl font-bold">Compte</h1>
        <Link to="/comptes" className="text-sm underline">
          Retour à la liste des comptes
        </Link>
      </header>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <UserDetail id={id} />
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
