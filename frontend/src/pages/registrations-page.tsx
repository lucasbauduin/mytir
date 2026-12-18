import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { RegistrationList } from '@/features/registrations/registration-list'

export function RegistrationsPage() {
  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Inscriptions</h1>
      <Card>
        <CardTitle>Liste des inscriptions</CardTitle>
        <CardContent>
          <RegistrationList />
        </CardContent>
      </Card>
    </main>
  )
}
