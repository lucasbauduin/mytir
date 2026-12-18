import { Link, useNavigate } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { useCurrentUser } from '@/features/auth/use-auth'
import { CompetitionForm } from '@/features/competitions/competition-form'

export function CompetitionCreatePage() {
  const { data: user } = useCurrentUser()
  const navigate = useNavigate()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <header>
        <h1 className="text-3xl font-bold">Nouvelle compétition</h1>
        <Link to="/competitions" className="text-sm underline">
          Retour aux compétitions
        </Link>
      </header>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <Card>
          <CardTitle>Informations</CardTitle>
          <CardContent>
            <CompetitionForm
              onSaved={(saved) => navigate(`/competitions/${saved.id}`)}
            />
          </CardContent>
        </Card>
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
