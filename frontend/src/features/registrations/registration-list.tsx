import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { CancelRegistration } from '@/features/registrations/cancel-registration'
import { ExportRegistrations } from '@/features/registrations/export-registrations'
import { ChangeRegistration } from '@/features/registrations/change-registration'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { useCompetitions } from '@/features/competitions/use-competitions'
import { useDisciplines } from '@/features/referentials/use-referentials'
import {
  reasonLabels,
  statusLabels,
  type RegistrationFilters,
} from '@/features/registrations/schemas'
import { useAllRegistrations } from '@/features/registrations/use-registrations'
import { formatDate } from '@/features/seasons/format'
import { useSeries } from '@/features/series/use-series'

const fieldClass =
  'border-input bg-background h-9 rounded-md border px-3 text-sm'

function SeriesFilter({
  competitionId,
  value,
  onChange,
}: {
  competitionId: string
  value: string
  onChange: (value: string) => void
}) {
  const series = useSeries(competitionId)
  return (
    <select
      aria-label="Filtrer par série"
      className={fieldClass}
      value={value}
      onChange={(event) => onChange(event.target.value)}
    >
      <option value="">Toutes les séries</option>
      {series.data?.map((item) => (
        <option key={item.id} value={item.id}>
          {formatDate(item.date)} {item.start_time}–{item.end_time} ·{' '}
          {item.discipline.name}
        </option>
      ))}
    </select>
  )
}

export function RegistrationList() {
  const [filters, setFilters] = useState<RegistrationFilters>({
    competition_id: '',
    discipline_id: '',
    series_id: '',
    last_name: '',
    first_name: '',
    page: 1,
  })
  const registrations = useAllRegistrations(filters)
  const competitions = useCompetitions()
  const disciplines = useDisciplines()
  const change = (patch: Partial<RegistrationFilters>) =>
    setFilters((current) => ({ ...current, page: 1, ...patch }))

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap gap-2">
        <select
          aria-label="Filtrer par compétition"
          className={fieldClass}
          value={filters.competition_id}
          onChange={(event) =>
            change({ competition_id: event.target.value, series_id: '' })
          }
        >
          <option value="">Toutes les compétitions</option>
          {competitions.data?.data.map((item) => (
            <option key={item.id} value={item.id}>
              {item.name}
            </option>
          ))}
        </select>
        <select
          aria-label="Filtrer par discipline"
          className={fieldClass}
          value={filters.discipline_id}
          onChange={(event) => change({ discipline_id: event.target.value })}
        >
          <option value="">Toutes les disciplines</option>
          {disciplines.data?.data.map((item) => (
            <option key={item.id} value={item.id}>
              {item.name}
            </option>
          ))}
        </select>
        {filters.competition_id && (
          <SeriesFilter
            competitionId={filters.competition_id}
            value={filters.series_id}
            onChange={(series_id) => change({ series_id })}
          />
        )}
        <input
          aria-label="Filtrer par nom"
          placeholder="Nom"
          className={fieldClass}
          value={filters.last_name}
          onChange={(event) => change({ last_name: event.target.value })}
        />
        <input
          aria-label="Filtrer par prénom"
          placeholder="Prénom"
          className={fieldClass}
          value={filters.first_name}
          onChange={(event) => change({ first_name: event.target.value })}
        />
      </div>
      <ExportRegistrations filters={filters} />

      {registrations.isPending && <p role="status">Chargement…</p>}
      {registrations.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(registrations.error)}
        </p>
      )}
      {registrations.data && registrations.data.data.length === 0 && (
        <p>Aucune inscription ne correspond aux filtres.</p>
      )}
      {registrations.data && registrations.data.data.length > 0 && (
        <>
          <ul className="flex flex-col gap-2 text-sm">
            {registrations.data.data.map((item) => (
              <li key={item.id}>
                {item.competitor?.last_name} {item.competitor?.first_name} ·{' '}
                {item.series.competition.name} · {item.series.discipline.name} ·{' '}
                {formatDate(item.series.date)} {item.series.start_time}–
                {item.series.end_time} · {statusLabels[item.status]}
                {item.cancellation_reason
                  ? ` · ${reasonLabels[item.cancellation_reason]}`
                  : ''}
                {item.cancellation_comment
                  ? ` · Commentaire interne : ${item.cancellation_comment}`
                  : ''}
                {item.status === 'CONFIRMED' &&
                  (item.series.competition.status === 'REGISTRATIONS_OPEN' ||
                    item.series.competition.status ===
                      'REGISTRATIONS_CLOSED') && (
                    <div className="mt-1 flex flex-col gap-2">
                      <ChangeRegistration
                        registrationId={item.id}
                        competitionId={item.series.competition.id}
                        currentSeriesId={item.series.id}
                        correction={
                          item.series.competition.status ===
                          'REGISTRATIONS_CLOSED'
                        }
                      />
                      <CancelRegistration
                        registrationId={item.id}
                        manager
                        correction={
                          item.series.competition.status ===
                          'REGISTRATIONS_CLOSED'
                        }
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
              disabled={filters.page <= 1}
              onClick={() => setFilters({ ...filters, page: filters.page - 1 })}
            >
              Précédent
            </Button>
            <span>
              Page {registrations.data.meta.current_page} /{' '}
              {registrations.data.meta.last_page}
            </span>
            <Button
              variant="outline"
              size="sm"
              disabled={filters.page >= registrations.data.meta.last_page}
              onClick={() => setFilters({ ...filters, page: filters.page + 1 })}
            >
              Suivant
            </Button>
          </div>
        </>
      )}
    </div>
  )
}
