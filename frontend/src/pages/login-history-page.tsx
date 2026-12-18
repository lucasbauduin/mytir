import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { LoginHistoryList } from '@/features/profile/login-history-list'

export function LoginHistoryPage() {
  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Historique de mes connexions</h1>
      <Card>
        <CardTitle>Connexions récentes</CardTitle>
        <CardContent>
          <LoginHistoryList />
        </CardContent>
      </Card>
    </main>
  )
}
