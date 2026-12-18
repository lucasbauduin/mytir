import { Link, useParams } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { useCurrentUser } from '@/features/auth/use-auth'
import { CompetitionDetails } from '@/features/competitions/competition-details'
import { CompetitionLifecycleActions } from '@/features/competitions/competition-lifecycle-actions'
import { CompetitionForm } from '@/features/competitions/competition-form'
import { SeriesSection } from '@/features/series/series-section'
import { useCompetition } from '@/features/competitions/use-competitions'
import { ApiError } from '@/services/api'

function CompetitionView({ id, manager }: { id: string; manager: boolean }) {
  const competition = useCompetition(id)

  if (competition.isPending) return <p role="status">Chargement…</p>
  if (competition.isError) {
    const notFound =
      competition.error instanceof ApiError && competition.error.status === 404
    return (
      <p role="alert" className="text-destructive text-sm">
        {notFound
          ? 'Compétition introuvable.'
          : apiErrorMessage(competition.error)}
      </p>
    )
  }

  return (
    <>
      <Card>
        <CardTitle>{competition.data.name}</CardTitle>
        <CardContent>
          <CompetitionDetails competition={competition.data} />
        </CardContent>
      </Card>
      <Card>
        <CardTitle>Séries</CardTitle>
        <CardContent>
          <SeriesSection competition={competition.data} manager={manager} />
        </CardContent>
      </Card>
      {manager && (
        <Card>
          <CardTitle>Statut</CardTitle>
          <CardContent>
            <CompetitionLifecycleActions competition={competition.data} />
          </CardContent>
        </Card>
      )}
      {manager && (
        <Card>
          <CardTitle>Modifier</CardTitle>
          <CardContent>
            <CompetitionForm
              key={JSON.stringify(competition.data)}
              competition={competition.data}
            />
          </CardContent>
        </Card>
      )}
    </>
  )
}

export function CompetitionDetailPage() {
  const { id = '' } = useParams()
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <header>
        <h1 className="text-3xl font-bold">Compétition</h1>
        <Link to="/competitions" className="text-sm underline">
          Retour aux compétitions
        </Link>
      </header>
      <CompetitionView id={id} manager={user?.role === 'SPORTS_MANAGEMENT'} />
    </main>
  )
}
