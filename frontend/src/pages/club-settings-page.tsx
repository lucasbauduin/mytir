import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { useCurrentUser } from '@/features/auth/use-auth'
import { ClubSettingsManager } from '@/features/club/club-settings-manager'

export function ClubSettingsPage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Paramètres du club</h1>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <Card>
          <CardTitle>Informations du club</CardTitle>
          <CardContent>
            <ClubSettingsManager />
          </CardContent>
        </Card>
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
