import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { SeriesParticipants } from '@/features/attendance/series-participants'
import { apiErrorMessage } from '@/features/account/api-error-message'
import type { Competition } from '@/features/competitions/schemas'
import { formatDate } from '@/features/seasons/format'
import { SeriesRegistrationHistory } from '@/features/registrations/registration-history'
import { RegisterControl } from '@/features/registrations/register-control'
import { useMyRegistrations } from '@/features/registrations/use-registrations'
import { SeriesActions } from '@/features/series/series-actions'
import { SeriesForm } from '@/features/series/series-form'
import { useSeries } from '@/features/series/use-series'

export function SeriesSection({
  competition,
  manager,
}: {
  competition: Competition
  manager: boolean
}) {
  const series = useSeries(competition.id)
  const [editing, setEditing] = useState<string | null>(null)
  const closed =
    competition.status === 'FINISHED' || competition.status === 'CANCELLED'
  const open = competition.status === 'REGISTRATIONS_OPEN'
  const correction = manager && competition.status === 'REGISTRATIONS_CLOSED'
  const mine = useMyRegistrations(1, 100, !manager && open)
  const registeredSeries = new Set(
    mine.data?.data
      .filter((registration) => registration.status === 'CONFIRMED')
      .map((registration) => registration.series.id),
  )

  if (series.isPending) return <p role="status">Chargement des séries…</p>
  if (series.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(series.error)}
      </p>
    )
  }

  return (
    <div className="flex flex-col gap-4">
      {series.data.length === 0 ? (
        <p className="text-sm">Aucune série pour cette compétition.</p>
      ) : (
        <ul className="flex flex-col gap-3">
          {series.data.map((item) => (
            <li key={item.id} className="flex flex-col gap-2 text-sm">
              <div className="flex flex-wrap items-center gap-2">
                <span>
                  {formatDate(item.date)} · {item.start_time}–{item.end_time} ·{' '}
                  {item.discipline.name} · {item.capacity} places
                </span>
                {item.is_cancelled && <strong>Annulée</strong>}
                {manager && item.can_edit && (
                  <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                      setEditing(editing === item.id ? null : item.id)
                    }
                  >
                    Modifier
                  </Button>
                )}
              </div>
              {(open || correction) && !item.is_cancelled && (
                <RegisterControl
                  seriesId={item.id}
                  manager={manager}
                  registered={registeredSeries.has(item.id)}
                  correction={correction}
                />
              )}
              {manager &&
                !item.is_cancelled &&
                (correction || competition.status === 'FINISHED') && (
                  <SeriesParticipants seriesId={item.id} sheetAvailable />
                )}
              {manager && <SeriesRegistrationHistory seriesId={item.id} />}
              {manager && (item.can_cancel || item.can_delete) && (
                <SeriesActions series={item} competitionId={competition.id} />
              )}
              {editing === item.id && (
                <SeriesForm
                  competition={competition}
                  series={item}
                  onDone={() => setEditing(null)}
                />
              )}
            </li>
          ))}
        </ul>
      )}
      {manager && !closed && (
        <div className="flex flex-col gap-2">
          <h3 className="font-medium">Ajouter une série</h3>
          {competition.disciplines.length === 0 ? (
            <p className="text-sm">
              Associez d’abord une discipline à la compétition.
            </p>
          ) : (
            <SeriesForm competition={competition} />
          )}
        </div>
      )}
      {manager && closed && (
        <p className="text-sm">
          La compétition est terminée ou annulée : les séries ne sont plus
          modifiables.
        </p>
      )}
    </div>
  )
}
