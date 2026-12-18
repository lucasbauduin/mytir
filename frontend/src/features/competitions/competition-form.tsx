import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import { lifecycleErrorMessage } from '@/features/competitions/lifecycle-errors'
import {
  competitionFormSchema,
  type Competition,
  type CompetitionFormValues,
} from '@/features/competitions/schemas'
import { useSaveCompetition } from '@/features/competitions/use-competitions'
import {
  useDisciplines,
  useShootingRanges,
} from '@/features/referentials/use-referentials'

export function CompetitionForm({
  competition,
  onSaved,
}: {
  competition?: Competition
  onSaved?: (saved: Competition) => void
}) {
  const save = useSaveCompetition(competition?.id)
  const ranges = useShootingRanges()
  const disciplines = useDisciplines()
  const editDescriptive = competition?.can_edit ?? true
  const editPlanning = competition?.can_edit_planning ?? true
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<CompetitionFormValues>({
    resolver: zodResolver(competitionFormSchema),
    defaultValues: {
      name: competition?.name ?? '',
      shooting_range_id: competition?.shooting_range.id ?? '',
      start_date: competition?.start_date ?? '',
      end_date: competition?.end_date ?? '',
      description: competition?.description ?? '',
      discipline_ids: competition?.disciplines.map((d) => d.id) ?? [],
    },
  })

  if (ranges.isPending || disciplines.isPending) {
    return <p role="status">Chargement…</p>
  }
  if (ranges.isError || disciplines.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(ranges.error ?? disciplines.error)}
      </p>
    )
  }

  const currentRangeId = competition?.shooting_range.id
  const currentDisciplineIds = new Set(
    competition?.disciplines.map((d) => d.id),
  )
  const rangeOptions = ranges.data.data.filter(
    (r) => r.is_active || r.id === currentRangeId,
  )
  const disciplineOptions = disciplines.data.data.filter(
    (d) => d.is_active || currentDisciplineIds.has(d.id),
  )

  return (
    <form
      onSubmit={handleSubmit((values) =>
        save.mutate(values, { onSuccess: (r) => onSaved?.(r.data) }),
      )}
      className="flex flex-col gap-3"
      noValidate
    >
      <FormField
        id="competition-name"
        label="Nom"
        error={errors.name?.message}
        disabled={!editDescriptive}
        {...register('name')}
      />
      <FormField
        id="competition-range"
        label="Stand"
        error={errors.shooting_range_id?.message}
      >
        <select
          id="competition-range"
          disabled={!editDescriptive}
          className="rounded-md border px-2 py-1.5"
          {...register('shooting_range_id')}
        >
          <option value="">Choisir un stand…</option>
          {rangeOptions.map((range) => (
            <option key={range.id} value={range.id}>
              {range.name} — {range.city}
              {!range.is_active && ' (inactif)'}
            </option>
          ))}
        </select>
      </FormField>
      <FormField
        id="competition-start"
        label="Date de début"
        type="date"
        error={errors.start_date?.message}
        disabled={!editPlanning}
        {...register('start_date')}
      />
      <FormField
        id="competition-end"
        label="Date de fin"
        type="date"
        error={errors.end_date?.message}
        disabled={!editPlanning}
        {...register('end_date')}
      />
      <FormField
        id="competition-description"
        label="Description (facultative)"
        error={errors.description?.message}
        disabled={!editDescriptive}
        {...register('description')}
      />
      <fieldset className="flex flex-col gap-1" disabled={!editPlanning}>
        <legend className="text-sm font-medium">Disciplines</legend>
        {disciplineOptions.length === 0 && (
          <p className="text-sm">Aucune discipline active disponible.</p>
        )}
        {disciplineOptions.map((discipline) => (
          <label
            key={discipline.id}
            className="flex items-center gap-2 text-sm"
          >
            <input
              type="checkbox"
              value={discipline.id}
              {...register('discipline_ids')}
            />
            {discipline.name}
            {!discipline.is_active && ' (inactive)'}
          </label>
        ))}
      </fieldset>
      {competition && !editPlanning && editDescriptive && (
        <p role="status" className="text-sm">
          Les dates et les disciplines ne sont plus modifiables à ce stade.
        </p>
      )}
      {save.isError && (
        <p role="alert" className="text-destructive text-sm">
          {lifecycleErrorMessage(save.error)}
        </p>
      )}
      {save.isSuccess && competition && <p role="status">Enregistré.</p>}
      <Button type="submit" disabled={save.isPending || !editDescriptive}>
        {competition ? 'Enregistrer' : 'Créer la compétition'}
      </Button>
    </form>
  )
}
