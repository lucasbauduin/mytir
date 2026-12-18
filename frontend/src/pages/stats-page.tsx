import { useCurrentUser } from '@/features/auth/use-auth'
import { StatsDashboard } from '@/features/stats/stats-dashboard'

export function StatsPage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-5xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Tableau de bord</h1>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <StatsDashboard />
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
