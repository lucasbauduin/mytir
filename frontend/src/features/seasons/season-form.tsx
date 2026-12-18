import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import {
  seasonFormSchema,
  type Season,
  type SeasonFormValues,
} from '@/features/seasons/schemas'
import { useSaveSeason } from '@/features/seasons/use-seasons'

/** Dates figées une fois la saison commencée (contrôlé aussi côté serveur). */
export function SeasonForm({
  season,
  onSaved,
}: {
  season?: Season
  onSaved?: () => void
}) {
  const save = useSaveSeason(season?.id)
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<SeasonFormValues>({
    resolver: zodResolver(seasonFormSchema),
    defaultValues: {
      name: season?.name ?? '',
      start_date: season?.start_date ?? '',
      end_date: season?.end_date ?? '',
      is_active: season?.is_active ?? true,
    },
  })
  const datesLocked = season?.has_started ?? false

  const onSubmit = handleSubmit((values) => {
    const payload = datesLocked
      ? { name: values.name, is_active: values.is_active }
      : values
    save.mutate(payload, {
      onSuccess: () => {
        if (!season) reset()
        onSaved?.()
      },
    })
  })

  return (
    <form onSubmit={onSubmit} className="flex flex-col gap-3" noValidate>
      <FormField
        id="season-name"
        label="Nom"
        error={errors.name?.message}
        {...register('name')}
      />
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <FormField
          id="season-start"
          label="Début (inclus)"
          type="date"
          disabled={datesLocked}
          error={errors.start_date?.message}
          {...register('start_date')}
        />
        <FormField
          id="season-end"
          label="Fin (incluse)"
          type="date"
          disabled={datesLocked}
          error={errors.end_date?.message}
          {...register('end_date')}
        />
      </div>
      {datesLocked && (
        <p className="text-muted-foreground text-sm">
          Les dates d’une saison commencée ne sont plus modifiables.
        </p>
      )}
      <label className="flex items-center gap-2 text-sm">
        <input type="checkbox" {...register('is_active')} />
        Saison active (accepte de nouvelles compétitions)
      </label>
      {save.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(save.error)}
        </p>
      )}
      {save.isSuccess && season && (
        <p role="status" className="text-sm">
          Saison enregistrée.
        </p>
      )}
      <Button type="submit" disabled={save.isPending}>
        {season ? 'Enregistrer' : 'Créer la saison'}
      </Button>
    </form>
  )
}
