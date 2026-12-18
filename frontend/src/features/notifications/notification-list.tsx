import { useState } from 'react'
import { Link } from 'react-router'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import {
  useMarkNotificationRead,
  useNotifications,
} from '@/features/notifications/use-notifications'

export function NotificationList() {
  const [page, setPage] = useState(1)
  const notifications = useNotifications(page)
  const markRead = useMarkNotificationRead()

  if (notifications.isPending) return <p>Chargement…</p>
  if (notifications.isError)
    return <p role="alert">{apiErrorMessage(notifications.error)}</p>

  const { data, meta } = notifications.data
  if (data.length === 0) return <p>Aucune notification.</p>

  return (
    <div className="flex flex-col gap-3">
      <ul className="flex flex-col gap-2">
        {data.map((item) => (
          <li
            key={item.id}
            className={`rounded-md border p-3 ${item.read_at ? '' : 'bg-muted font-medium'}`}
          >
            <p>{item.title}</p>
            <p className="text-sm font-normal">{item.message}</p>
            <div className="mt-2 flex flex-wrap items-center gap-3 text-sm">
              {item.created_at && (
                <time dateTime={item.created_at}>
                  {new Date(item.created_at).toLocaleString('fr-FR')}
                </time>
              )}
              {item.link && (
                <Link
                  to={item.link}
                  className="underline"
                  onClick={() => !item.read_at && markRead.mutate(item.id)}
                >
                  Consulter
                </Link>
              )}
              {item.read_at ? (
                <span>Lue</span>
              ) : (
                <Button
                  size="sm"
                  variant="outline"
                  disabled={markRead.isPending}
                  onClick={() => markRead.mutate(item.id)}
                >
                  Marquer comme lue
                </Button>
              )}
            </div>
          </li>
        ))}
      </ul>
      {meta.last_page > 1 && (
        <div className="flex items-center gap-3">
          <Button
            variant="outline"
            size="sm"
            disabled={page <= 1}
            onClick={() => setPage(page - 1)}
          >
            Précédent
          </Button>
          <span>
            Page {meta.current_page} / {meta.last_page}
          </span>
          <Button
            variant="outline"
            size="sm"
            disabled={page >= meta.last_page}
            onClick={() => setPage(page + 1)}
          >
            Suivant
          </Button>
        </div>
      )}
    </div>
  )
}
