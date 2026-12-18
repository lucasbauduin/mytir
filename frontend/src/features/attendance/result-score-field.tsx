import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { scoreInputSchema } from '@/features/attendance/schemas'
import { useRecordResult } from '@/features/attendance/use-attendance'
import { attendanceErrorMessage } from '@/features/attendance/attendance-errors'

/** Saisie et correction du score d'un participant présent (REGLES_METIER §8.2). */
export function ResultScoreField({
  seriesId,
  registrationId,
  name,
  score,
  open,
}: {
  seriesId: string
  registrationId: string
  name: string
  score: string | null
  open: boolean
}) {
  const [value, setValue] = useState(score ?? '')
  const [invalid, setInvalid] = useState<string | null>(null)
  const record = useRecordResult(seriesId)

  function submit() {
    const parsed = scoreInputSchema.safeParse(value)
    if (!parsed.success) {
      setInvalid(parsed.error.issues[0]?.message ?? 'Score invalide.')
      return
    }
    setInvalid(null)
    record.mutate({ registrationId, score: parsed.data })
  }

  return (
    <span className="flex flex-wrap items-center gap-2">
      <input
        aria-label={`Score de ${name}`}
        inputMode="decimal"
        className="border-input w-24 rounded-md border px-2 py-1"
        value={value}
        disabled={!open || record.isPending}
        onChange={(event) => setValue(event.target.value)}
      />
      <Button
        type="button"
        size="sm"
        variant="outline"
        disabled={!open || record.isPending || value.trim() === ''}
        onClick={submit}
      >
        {score === null ? 'Enregistrer' : 'Corriger'}
        <span className="sr-only"> le score de {name}</span>
      </Button>
      {invalid && (
        <span role="alert" className="text-destructive text-sm">
          {invalid}
        </span>
      )}
      {record.isError && (
        <span role="alert" className="text-destructive text-sm">
          {attendanceErrorMessage(record.error)}
        </span>
      )}
    </span>
  )
}
