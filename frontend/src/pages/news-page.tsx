import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { useCurrentUser } from '@/features/auth/use-auth'
import { NewsForm } from '@/features/news/news-form'
import { NewsList } from '@/features/news/news-list'

export function NewsPage() {
  const { data: user } = useCurrentUser()
  const manager = user?.role === 'SPORTS_MANAGEMENT'

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Actualités</h1>
      {manager && (
        <Card>
          <CardTitle>Nouvelle actualité</CardTitle>
          <CardContent>
            <NewsForm />
          </CardContent>
        </Card>
      )}
      <Card>
        <CardTitle>Liste des actualités</CardTitle>
        <CardContent>
          <NewsList manager={manager} />
        </CardContent>
      </Card>
    </main>
  )
}
