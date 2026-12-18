import { Link, useParams } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { useCurrentUser } from '@/features/auth/use-auth'
import { NewsActions } from '@/features/news/news-actions'
import { NewsForm } from '@/features/news/news-form'
import { NewsStatusBadge } from '@/features/news/news-status-badge'
import { useNews } from '@/features/news/use-news'

export function NewsDetailPage() {
  const { id = '' } = useParams()
  const { data: user } = useCurrentUser()
  const manager = user?.role === 'SPORTS_MANAGEMENT'
  const news = useNews(id)

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <Link to="/actualites" className="text-sm underline">
        Retour aux actualités
      </Link>
      {news.isPending && <p role="status">Chargement…</p>}
      {news.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(news.error)}
        </p>
      )}
      {news.isSuccess && (
        <>
          <article className="flex flex-col gap-2">
            <h1 className="text-3xl font-bold">{news.data.title}</h1>
            <p className="text-sm">
              {news.data.published_at
                ? `Publiée le ${new Date(news.data.published_at).toLocaleDateString('fr-FR')}`
                : 'Non publiée'}
              {manager && (
                <>
                  {' · '}
                  <NewsStatusBadge status={news.data.status} />
                </>
              )}
            </p>
            <p className="whitespace-pre-line">{news.data.content}</p>
          </article>
          {manager && (
            <>
              <Card>
                <CardTitle>Statut</CardTitle>
                <CardContent>
                  <NewsActions news={news.data} />
                </CardContent>
              </Card>
              <Card>
                <CardTitle>Modifier</CardTitle>
                <CardContent>
                  <NewsForm key={news.data.updated_at} news={news.data} />
                </CardContent>
              </Card>
            </>
          )}
        </>
      )}
    </main>
  )
}
