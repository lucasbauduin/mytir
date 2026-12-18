import { Link } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { useCurrentUser } from '@/features/auth/use-auth'
import { SeasonForm } from '@/features/seasons/season-form'
import { SeasonList } from '@/features/seasons/season-list'

export function SeasonsPage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Saisons</h1>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <>
          <Card>
            <CardTitle>Liste des saisons</CardTitle>
            <CardContent>
              <SeasonList />
            </CardContent>
          </Card>
          <Card>
            <CardTitle>Nouvelle saison</CardTitle>
            <CardContent>
              <SeasonForm />
            </CardContent>
          </Card>
          <Link to="/categories" className="text-sm underline">
            Catégories génériques
          </Link>
        </>
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
