import { useState } from 'react'
import { Link } from 'react-router'

import { apiErrorMessage } from '@/features/account/api-error-message'
import { NewsStatusBadge } from '@/features/news/news-status-badge'
import { newsStatuses, newsStatusLabels } from '@/features/news/schemas'
import { useNewsList } from '@/features/news/use-news'

export function NewsList({ manager }: { manager: boolean }) {
  const [status, setStatus] = useState('')
  const news = useNewsList(manager ? status : undefined)

  return (
    <div className="flex flex-col gap-4">
      {manager && (
        <label className="flex items-center gap-2 text-sm">
          Statut
          <select
            value={status}
            onChange={(event) => setStatus(event.target.value)}
            className="rounded-md border px-2 py-1"
          >
            <option value="">Tous</option>
            {newsStatuses.map((value) => (
              <option key={value} value={value}>
                {newsStatusLabels[value]}
              </option>
            ))}
          </select>
        </label>
      )}
      {news.isPending && <p role="status">Chargement…</p>}
      {news.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(news.error)}
        </p>
      )}
      {news.isSuccess && news.data.data.length === 0 && (
        <p role="status">Aucune actualité pour le moment.</p>
      )}
      {news.isSuccess && (
        <ul className="flex flex-col gap-3">
          {news.data.data.map((item) => (
            <li key={item.id} className="flex flex-col gap-0.5">
              <Link
                to={`/actualites/${item.id}`}
                className="font-medium underline"
              >
                {item.title}
              </Link>
              <span className="text-sm">
                {item.published_at
                  ? new Date(item.published_at).toLocaleDateString('fr-FR')
                  : 'Non publiée'}
                {manager && (
                  <>
                    {' · '}
                    <NewsStatusBadge status={item.status} />
                  </>
                )}
              </span>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
