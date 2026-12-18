import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { seriesErrorMessage } from '@/features/series/series-errors'
import type { Series } from '@/features/series/schemas'
import { useSeriesAction } from '@/features/series/use-series'

type Action = 'cancel' | 'delete'

const labels: Record<Action, { button: string; warning: string }> = {
  cancel: {
    button: 'Annuler la série',
    warning:
      'La série sera annulée et ne sera plus modifiable ; son historique est conservé.',
  },
  delete: {
    button: 'Supprimer la série',
    warning: 'La série sera supprimée définitivement.',
  },
}

export function SeriesActions({
  series,
  competitionId,
}: {
  series: Series
  competitionId: string
}) {
  const mutation = useSeriesAction(competitionId, series.id)
  const [pending, setPending] = useState<Action | null>(null)
  const available: Action[] = [
    ...(series.can_cancel ? (['cancel'] as const) : []),
    ...(series.can_delete ? (['delete'] as const) : []),
  ]

  return (
    <div className="flex flex-col gap-2">
      {mutation.isError && (
        <p role="alert" className="text-destructive text-sm">
          {seriesErrorMessage(mutation.error)}
        </p>
      )}
      {pending ? (
        <div className="flex flex-col gap-2 text-sm">
          <p>
            {labels[pending].warning} Confirmer : {labels[pending].button} (
            {series.start_time}–{series.end_time}) ?
          </p>
          <div className="flex flex-wrap gap-2">
            <Button
              disabled={mutation.isPending}
              onClick={() =>
                mutation.mutate(pending, { onSettled: () => setPending(null) })
              }
            >
              Confirmer
            </Button>
            <Button variant="outline" onClick={() => setPending(null)}>
              Renoncer
            </Button>
          </div>
        </div>
      ) : (
        <div className="flex flex-wrap gap-2">
          {available.map((action) => (
            <Button
              key={action}
              type="button"
              variant="outline"
              onClick={() => {
                mutation.reset()
                setPending(action)
              }}
            >
              {labels[action].button}
            </Button>
          ))}
        </div>
      )}
    </div>
  )
}
