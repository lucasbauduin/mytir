import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import {
  originLabels,
  reasonLabels,
  statusLabels,
  type Registration,
} from '@/features/registrations/schemas'
import {
  useMyRegistrationHistory,
  useSeriesRegistrationHistory,
} from '@/features/registrations/use-registrations'
import { formatDate } from '@/features/seasons/format'

function formatDateTime(value: string) {
  return new Date(value).toLocaleString('fr-FR')
}

function HistoryItem({
  item,
  showCompetitor,
}: {
  item: Registration
  showCompetitor: boolean
}) {
  return (
    <li className="flex flex-col gap-1">
      <span>
        {showCompetitor && item.competitor
          ? `${item.competitor.last_name} ${item.competitor.first_name} · `
          : ''}
        {item.series.competition.name} · {item.series.discipline.name} ·{' '}
        {formatDate(item.series.date)} {item.series.start_time}–
        {item.series.end_time} · {statusLabels[item.status]}
      </span>
      <ul className="text-muted-foreground flex flex-col pl-4 text-xs">
        {item.events?.map((event) => (
          <li key={event.type}>
            {eventLabels[event.type](event.replaced_by_series_change)} le{' '}
            {formatDateTime(event.at)} · {originLabels[event.origin]}
            {event.reason ? ` · ${reasonLabels[event.reason]}` : ''}
          </li>
        ))}
        {item.cancelled_by && (
          <li>
            Annulée par {item.cancelled_by.first_name}{' '}
            {item.cancelled_by.last_name}
          </li>
        )}
        {item.cancellation_comment && (
          <li>Commentaire interne : {item.cancellation_comment}</li>
        )}
      </ul>
    </li>
  )
}

const eventLabels = {
  REGISTERED: () => 'Inscription',
  SERIES_CHANGED: () => 'Inscription par changement de série',
  CANCELLED: (replaced?: boolean) =>
    replaced ? 'Annulation (changement de série)' : 'Annulation',
}

function HistoryList({
  query,
  showCompetitor,
  empty,
}: {
  query: ReturnType<typeof useMyRegistrationHistory>
  showCompetitor: boolean
  empty: string
}) {
  if (query.isPending) return <p role="status">Chargement…</p>
  if (query.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(query.error)}
      </p>
    )
  }
  if (query.data.data.length === 0) return <p className="text-sm">{empty}</p>
  return (
    <ul className="flex flex-col gap-3 text-sm">
      {query.data.data.map((item) => (
        <HistoryItem
          key={item.id}
          item={item}
          showCompetitor={showCompetitor}
        />
      ))}
    </ul>
  )
}

export function MyRegistrationHistory() {
  const [page, setPage] = useState(1)
  const history = useMyRegistrationHistory(page)
  const meta = history.data?.meta
  return (
    <div className="flex flex-col gap-4">
      <HistoryList
        query={history}
        showCompetitor={false}
        empty="Aucun historique d’inscription."
      />
      {meta && meta.last_page > 1 && (
        <div className="flex items-center gap-4 text-sm">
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

export function SeriesRegistrationHistory({ seriesId }: { seriesId: string }) {
  const [open, setOpen] = useState(false)
  const history = useSeriesRegistrationHistory(seriesId, open)
  return (
    <details onToggle={(event) => setOpen(event.currentTarget.open)}>
      <summary className="cursor-pointer text-sm">
        Historique des inscriptions
      </summary>
      {open && (
        <HistoryList
          query={history as ReturnType<typeof useMyRegistrationHistory>}
          showCompetitor
          empty="Aucune inscription pour cette série."
        />
      )}
    </details>
  )
}
