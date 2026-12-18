import { useState } from 'react'

import { Button } from '@/components/ui/button'
import {
  correctionBody,
  correctionReady,
  emptyCorrection,
} from '@/features/registrations/correction'
import { CorrectionFields } from '@/features/registrations/correction-fields'
import { registrationErrorMessage } from '@/features/registrations/registration-errors'
import { useChangeRegistrationSeries } from '@/features/registrations/use-registrations'
import { formatDate } from '@/features/seasons/format'
import { useSeries } from '@/features/series/use-series'

export function ChangeRegistration({
  registrationId,
  competitionId,
  currentSeriesId,
  correction = false,
}: {
  registrationId: string
  competitionId: string
  currentSeriesId: string
  correction?: boolean
}) {
  const [open, setOpen] = useState(false)
  const [seriesId, setSeriesId] = useState('')
  const [state, setState] = useState(emptyCorrection)
  const series = useSeries(competitionId)
  const change = useChangeRegistrationSeries()

  if (!open) {
    return (
      <Button
        type="button"
        variant="outline"
        size="sm"
        onClick={() => setOpen(true)}
      >
        Changer de série
      </Button>
    )
  }

  const choices = (series.data ?? []).filter(
    (item) => item.id !== currentSeriesId && !item.is_cancelled,
  )

  return (
    <div className="flex flex-col gap-2">
      <select
        aria-label="Nouvelle série"
        className="border-input bg-background h-9 rounded-md border px-3 text-sm"
        value={seriesId}
        onChange={(event) => setSeriesId(event.target.value)}
      >
        <option value="">Choisir la nouvelle série</option>
        {choices.map((item) => (
          <option key={item.id} value={item.id}>
            {formatDate(item.date)} {item.start_time}–{item.end_time} ·{' '}
            {item.discipline.name}
          </option>
        ))}
      </select>
      {correction && <CorrectionFields state={state} onChange={setState} />}
      <div className="flex gap-2">
        <Button
          type="button"
          size="sm"
          disabled={
            !seriesId || change.isPending || !correctionReady(correction, state)
          }
          onClick={() =>
            change.mutate(
              {
                registrationId,
                seriesId,
                ...correctionBody(correction, state),
              },
              { onSuccess: () => setOpen(false) },
            )
          }
        >
          Confirmer le changement
        </Button>
        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() => setOpen(false)}
        >
          Retour
        </Button>
      </div>
      {change.isError && (
        <p role="alert" className="text-destructive text-sm">
          {registrationErrorMessage(change.error)}
        </p>
      )}
    </div>
  )
}
