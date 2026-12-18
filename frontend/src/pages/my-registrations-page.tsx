import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { MyRegistrationHistory } from '@/features/registrations/registration-history'
import { MyRegistrations } from '@/features/registrations/my-registrations'

export function MyRegistrationsPage() {
  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Mes inscriptions</h1>
      <Card>
        <CardTitle>Mes séries</CardTitle>
        <CardContent>
          <MyRegistrations />
        </CardContent>
      </Card>
      <Card>
        <CardTitle>Mon historique</CardTitle>
        <CardContent>
          <MyRegistrationHistory />
        </CardContent>
      </Card>
    </main>
  )
}
