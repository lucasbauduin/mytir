import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { formatAuditDate } from '@/features/audit-logs/schemas'
import {
  emptyMyHistoryFilters,
  type MyHistoryEvent,
  type MyHistoryFilters,
} from '@/features/my-history/schemas'
import { useMyHistory } from '@/features/my-history/use-my-history'

const inputClass =
  'border-input bg-background h-9 rounded-md border px-3 text-sm'

function seriesLabel(event: MyHistoryEvent) {
  const parts = [event.competition_name, event.discipline_name].filter(Boolean)
  if (event.series_date) {
    const date = new Date(`${event.series_date}T00:00:00`).toLocaleDateString(
      'fr-FR',
    )
    const hours = event.series_start_time
      ? ` ${event.series_start_time}–${event.series_end_time}`
      : ''
    parts.push(`${date}${hours}`)
  }
  return parts.join(' · ')
}

export function MyHistoryList() {
  const [draft, setDraft] = useState<MyHistoryFilters>(emptyMyHistoryFilters)
  const [filters, setFilters] = useState<MyHistoryFilters>(
    emptyMyHistoryFilters,
  )
  const [page, setPage] = useState(1)
  const history = useMyHistory(filters, page)

  return (
    <div className="flex flex-col gap-4">
      <form
        className="flex flex-wrap items-end gap-3"
        onSubmit={(event) => {
          event.preventDefault()
          setFilters(draft)
          setPage(1)
        }}
      >
        <label className="flex flex-col gap-1 text-sm">
          Du
          <input
            type="date"
            className={inputClass}
            value={draft.from}
            onChange={(event) =>
              setDraft({ ...draft, from: event.target.value })
            }
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          Au
          <input
            type="date"
            className={inputClass}
            value={draft.to}
            onChange={(event) => setDraft({ ...draft, to: event.target.value })}
          />
        </label>
        <Button type="submit">Filtrer</Button>
        <Button
          type="button"
          variant="outline"
          onClick={() => {
            setDraft(emptyMyHistoryFilters)
            setFilters(emptyMyHistoryFilters)
            setPage(1)
          }}
        >
          Réinitialiser
        </Button>
      </form>
      {history.isPending && <p>Chargement…</p>}
      {history.isError && <p role="alert">{apiErrorMessage(history.error)}</p>}
      {history.data && history.data.data.length === 0 && (
        <p>Aucun événement dans votre historique.</p>
      )}
      {history.data && history.data.data.length > 0 && (
        <ol className="flex flex-col gap-3">
          {history.data.data.map((event) => (
            <li key={event.id} className="rounded-md border p-3">
              <p className="text-muted-foreground text-sm">
                {formatAuditDate(event.occurred_at)} — {event.origin_label}
              </p>
              <p className="font-semibold">{event.type_label}</p>
              {seriesLabel(event) && <p>{seriesLabel(event)}</p>}
              {event.score && <p>Score : {event.score}</p>}
              {event.detail && <p>{event.detail}</p>}
            </li>
          ))}
        </ol>
      )}
      {history.data && history.data.meta.last_page > 1 && (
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
            Page {history.data.meta.current_page} /{' '}
            {history.data.meta.last_page}
          </span>
          <Button
            variant="outline"
            size="sm"
            disabled={page >= history.data.meta.last_page}
            onClick={() => setPage(page + 1)}
          >
            Suivant
          </Button>
        </div>
      )}
    </div>
  )
}
