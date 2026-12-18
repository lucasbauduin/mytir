import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import {
  shootingRangeFormSchema,
  type ShootingRange,
  type ShootingRangeFormValues,
} from '@/features/referentials/schemas'
import {
  useSaveShootingRange,
  useSetShootingRangeActive,
  useShootingRanges,
} from '@/features/referentials/use-referentials'

function ShootingRangeForm({
  range,
  onSaved,
}: {
  range?: ShootingRange
  onSaved?: () => void
}) {
  const key = range?.id ?? 'new'
  const save = useSaveShootingRange(range?.id)
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<ShootingRangeFormValues>({
    resolver: zodResolver(shootingRangeFormSchema),
    defaultValues: {
      name: range?.name ?? '',
      address: range?.address ?? '',
      postal_code: range?.postal_code ?? '',
      city: range?.city ?? '',
      additional_info: range?.additional_info ?? '',
    },
  })

  return (
    <form
      onSubmit={handleSubmit((values) =>
        save.mutate(values, {
          onSuccess: () => {
            if (!range) reset()
            onSaved?.()
          },
        }),
      )}
      className="flex flex-col gap-2"
      noValidate
    >
      <FormField
        id={`range-name-${key}`}
        label="Nom du stand"
        error={errors.name?.message}
        {...register('name')}
      />
      <FormField
        id={`range-address-${key}`}
        label="Adresse"
        error={errors.address?.message}
        {...register('address')}
      />
      <FormField
        id={`range-postal-${key}`}
        label="Code postal"
        error={errors.postal_code?.message}
        {...register('postal_code')}
      />
      <FormField
        id={`range-city-${key}`}
        label="Ville"
        error={errors.city?.message}
        {...register('city')}
      />
      <FormField
        id={`range-info-${key}`}
        label="Informations complémentaires"
        error={errors.additional_info?.message}
        {...register('additional_info')}
      />
      {save.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(save.error)}
        </p>
      )}
      <Button type="submit" disabled={save.isPending}>
        {range ? 'Enregistrer' : 'Ajouter le stand'}
      </Button>
    </form>
  )
}

export function ShootingRangeManager() {
  const ranges = useShootingRanges()
  const setActive = useSetShootingRangeActive()
  const [editing, setEditing] = useState<string | null>(null)

  if (ranges.isPending) return <p role="status">Chargement…</p>
  if (ranges.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(ranges.error)}
      </p>
    )
  }

  return (
    <div className="flex flex-col gap-4">
      {ranges.data.data.length === 0 && (
        <p role="status">Aucun stand pour le moment.</p>
      )}
      <ul className="flex flex-col gap-3">
        {ranges.data.data.map((range) => (
          <li key={range.id} className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span>
                {range.name} — {range.postal_code} {range.city}
                {!range.is_active && ' · inactif'}
              </span>
              <span className="flex gap-2">
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() =>
                    setEditing(editing === range.id ? null : range.id)
                  }
                >
                  Modifier
                </Button>
                <Button
                  size="sm"
                  variant="outline"
                  disabled={setActive.isPending}
                  onClick={() =>
                    setActive.mutate({ id: range.id, active: !range.is_active })
                  }
                >
                  {range.is_active ? 'Désactiver' : 'Activer'}
                </Button>
              </span>
            </div>
            {editing === range.id && (
              <ShootingRangeForm
                range={range}
                onSaved={() => setEditing(null)}
              />
            )}
          </li>
        ))}
      </ul>
      {setActive.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(setActive.error)}
        </p>
      )}
      <ShootingRangeForm />
    </div>
  )
}
