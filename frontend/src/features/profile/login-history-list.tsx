import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { useLoginHistory } from '@/features/profile/use-profile'

const dateFormat = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeStyle: 'medium',
})

export function LoginHistoryList() {
  const [page, setPage] = useState(1)
  const history = useLoginHistory(page)

  if (history.isPending) return <p role="status">Chargement…</p>
  if (history.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(history.error)}
      </p>
    )
  }

  const { data, meta } = history.data
  if (data.length === 0) return <p>Aucune connexion enregistrée.</p>

  return (
    <div className="flex flex-col gap-4">
      <ul className="flex flex-col gap-2 text-sm">
        {data.map((event) => (
          <li key={event.id}>
            <strong>
              {event.event_type === 'SUCCESS'
                ? 'Connexion réussie'
                : 'Tentative échouée'}
            </strong>
            {' · '}
            {event.created_at
              ? dateFormat.format(new Date(event.created_at))
              : ''}
            {' · '}
            {event.device_label} · {event.ip_address ?? 'IP inconnue'}
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap items-center gap-4 text-sm">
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
    </div>
  )
}
