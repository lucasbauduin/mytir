import { Link } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { useCurrentUser } from '@/features/auth/use-auth'
import { AgeCategoryManager } from '@/features/seasons/age-category-manager'

export function AgeCategoriesPage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <header>
        <h1 className="text-3xl font-bold">Catégories</h1>
        <Link to="/saisons" className="text-sm underline">
          Retour aux saisons
        </Link>
      </header>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <Card>
          <CardTitle>Catégories génériques</CardTitle>
          <CardContent>
            <AgeCategoryManager />
          </CardContent>
        </Card>
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
