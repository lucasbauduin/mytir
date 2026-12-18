import { useState } from 'react'
import { Link } from 'react-router'

import { Button } from '@/components/ui/button'
import { CancelRegistration } from '@/features/registrations/cancel-registration'
import { ChangeRegistration } from '@/features/registrations/change-registration'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { reasonLabels, statusLabels } from '@/features/registrations/schemas'
import { useMyRegistrations } from '@/features/registrations/use-registrations'
import { formatDate } from '@/features/seasons/format'

function formatScore(score: string): string {
  return Number(score).toLocaleString('fr-FR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })
}

export function MyRegistrations() {
  const [page, setPage] = useState(1)
  const registrations = useMyRegistrations(page)

  if (registrations.isPending) return <p role="status">Chargement…</p>
  if (registrations.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(registrations.error)}
      </p>
    )
  }
  const { data, meta } = registrations.data
  if (data.length === 0) return <p>Vous n’avez aucune inscription.</p>

  return (
    <div className="flex flex-col gap-4">
      <ul className="flex flex-col gap-2 text-sm">
        {data.map((item) => (
          <li key={item.id}>
            <Link
              to={`/competitions/${item.series.competition.id}`}
              className="underline"
            >
              {item.series.competition.name}
            </Link>
            {' · '}
            {item.series.discipline.name} · {formatDate(item.series.date)}{' '}
            {item.series.start_time}–{item.series.end_time} ·{' '}
            {statusLabels[item.status]}
            {item.series.is_cancelled ? ' · série annulée' : ''}
            {item.cancellation_reason
              ? ` · ${reasonLabels[item.cancellation_reason]}`
              : ''}
            {item.result && (
              <>
                {' · '}
                <strong>Résultat : {formatScore(item.result.score)}</strong>
              </>
            )}
            {item.status === 'CONFIRMED' &&
              item.series.competition.status === 'REGISTRATIONS_OPEN' && (
                <div className="mt-1 flex flex-col gap-2">
                  <ChangeRegistration
                    registrationId={item.id}
                    competitionId={item.series.competition.id}
                    currentSeriesId={item.series.id}
                  />
                  <CancelRegistration
                    registrationId={item.id}
                    manager={false}
                  />
                </div>
              )}
          </li>
        ))}
      </ul>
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
    </div>
  )
}
