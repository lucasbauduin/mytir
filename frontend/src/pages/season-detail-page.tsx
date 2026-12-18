import { Link, useParams } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { useCurrentUser } from '@/features/auth/use-auth'
import { RuleList } from '@/features/seasons/rule-list'
import { SeasonForm } from '@/features/seasons/season-form'
import { useSeason } from '@/features/seasons/use-seasons'

function SeasonDetail({ id }: { id: string }) {
  const season = useSeason(id)

  if (season.isPending) return <p role="status">Chargement…</p>
  if (season.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(season.error)}
      </p>
    )
  }

  return (
    <>
      <Card>
        <CardTitle>{season.data.name}</CardTitle>
        <CardContent>
          <SeasonForm key={JSON.stringify(season.data)} season={season.data} />
        </CardContent>
      </Card>
      <Card>
        <CardTitle>Règles de catégorie</CardTitle>
        <CardContent>
          <RuleList season={season.data} />
        </CardContent>
      </Card>
    </>
  )
}

export function SeasonDetailPage() {
  const { id = '' } = useParams()
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <header>
        <h1 className="text-3xl font-bold">Saison</h1>
        <Link to="/saisons" className="text-sm underline">
          Retour aux saisons
        </Link>
      </header>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <SeasonDetail id={id} />
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
