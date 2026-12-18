import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { FormField } from '@/features/account/form-field'
import type { Competition } from '@/features/competitions/schemas'
import { seriesErrorMessage } from '@/features/series/series-errors'
import {
  seriesFormSchema,
  type Series,
  type SeriesFormValues,
} from '@/features/series/schemas'
import { useCreateSeries, useUpdateSeries } from '@/features/series/use-series'

export function SeriesForm({
  competition,
  series,
  onDone,
}: {
  competition: Competition
  series?: Series
  onDone?: () => void
}) {
  const create = useCreateSeries(competition.id)
  const update = useUpdateSeries(competition.id, series?.id ?? '')
  const mutation = series ? update : create
  const scheduleLocked = series ? !series.can_edit_schedule : false
  const prefix = series ? `series-${series.id}` : 'series-new'
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<SeriesFormValues>({
    resolver: zodResolver(seriesFormSchema),
    defaultValues: {
      discipline_id: series?.discipline.id ?? '',
      date: series?.date ?? '',
      start_time: series?.start_time ?? '',
      end_time: series?.end_time ?? '',
      capacity: series?.capacity,
    },
  })

  const submit = (values: SeriesFormValues) => {
    const onSuccess = () => {
      if (!series) reset()
      onDone?.()
    }
    if (series) {
      const { date, start_time, end_time, capacity } = values
      update.mutate(
        scheduleLocked
          ? { capacity }
          : { date, start_time, end_time, capacity },
        { onSuccess },
      )
    } else {
      create.mutate(values, { onSuccess })
    }
  }

  return (
    <form
      onSubmit={handleSubmit(submit)}
      className="flex flex-col gap-3"
      noValidate
    >
      {!series && (
        <FormField
          id={`${prefix}-discipline`}
          label="Discipline"
          error={errors.discipline_id?.message}
        >
          <select
            id={`${prefix}-discipline`}
            className="rounded-md border px-2 py-1.5"
            {...register('discipline_id')}
          >
            <option value="">Choisir une discipline…</option>
            {competition.disciplines.map((d) => (
              <option key={d.id} value={d.id}>
                {d.name}
                {!d.is_active && ' (inactive)'}
              </option>
            ))}
          </select>
        </FormField>
      )}
      <FormField
        id={`${prefix}-date`}
        label="Date"
        type="date"
        min={competition.start_date}
        max={competition.end_date}
        error={errors.date?.message}
        disabled={scheduleLocked}
        {...register('date')}
      />
      <FormField
        id={`${prefix}-start`}
        label="Début"
        type="time"
        error={errors.start_time?.message}
        disabled={scheduleLocked}
        {...register('start_time')}
      />
      <FormField
        id={`${prefix}-end`}
        label="Fin"
        type="time"
        error={errors.end_time?.message}
        disabled={scheduleLocked}
        {...register('end_time')}
      />
      <FormField
        id={`${prefix}-capacity`}
        label="Capacité"
        type="number"
        min={1}
        error={errors.capacity?.message}
        {...register('capacity', { valueAsNumber: true })}
      />
      {scheduleLocked && (
        <p role="status" className="text-sm">
          Des inscriptions sont confirmées : seule la capacité est modifiable.
        </p>
      )}
      {mutation.isError && (
        <p role="alert" className="text-destructive text-sm">
          {seriesErrorMessage(mutation.error)}
        </p>
      )}
      <div className="flex flex-wrap gap-2">
        <Button type="submit" disabled={mutation.isPending}>
          {series ? 'Enregistrer la série' : 'Ajouter la série'}
        </Button>
        {series && (
          <Button type="button" variant="outline" onClick={onDone}>
            Fermer
          </Button>
        )}
      </div>
    </form>
  )
}
