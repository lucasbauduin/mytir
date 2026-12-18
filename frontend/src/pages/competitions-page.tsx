import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { CompetitionList } from '@/features/competitions/competition-list'
import { useCurrentUser } from '@/features/auth/use-auth'

export function CompetitionsPage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Compétitions</h1>
      <Card>
        <CardTitle>Liste des compétitions</CardTitle>
        <CardContent>
          <CompetitionList manager={user?.role === 'SPORTS_MANAGEMENT'} />
        </CardContent>
      </Card>
    </main>
  )
}
