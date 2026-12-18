import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { SessionsList } from '@/features/profile/sessions-list'

export function SessionsPage() {
  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Mes sessions</h1>
      <Card>
        <CardTitle>Sessions actives</CardTitle>
        <CardContent>
          <SessionsList />
        </CardContent>
      </Card>
    </main>
  )
}
