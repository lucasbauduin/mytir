import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import {
  disciplineFormSchema,
  type Discipline,
  type DisciplineFormValues,
} from '@/features/referentials/schemas'
import {
  useDisciplines,
  useSaveDiscipline,
  useSetDisciplineActive,
} from '@/features/referentials/use-referentials'

function DisciplineForm({
  discipline,
  onSaved,
}: {
  discipline?: Discipline
  onSaved?: () => void
}) {
  const key = discipline?.id ?? 'new'
  const save = useSaveDiscipline(discipline?.id)
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<DisciplineFormValues>({
    resolver: zodResolver(disciplineFormSchema),
    defaultValues: {
      name: discipline?.name ?? '',
      description: discipline?.description ?? '',
    },
  })

  return (
    <form
      onSubmit={handleSubmit((values) =>
        save.mutate(values, {
          onSuccess: () => {
            if (!discipline) reset()
            onSaved?.()
          },
        }),
      )}
      className="flex flex-col gap-2"
      noValidate
    >
      <FormField
        id={`discipline-name-${key}`}
        label="Nom de la discipline"
        error={errors.name?.message}
        {...register('name')}
      />
      <FormField
        id={`discipline-description-${key}`}
        label="Description"
        error={errors.description?.message}
        {...register('description')}
      />
      {save.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(save.error)}
        </p>
      )}
      <Button type="submit" disabled={save.isPending}>
        {discipline ? 'Enregistrer' : 'Ajouter la discipline'}
      </Button>
    </form>
  )
}

export function DisciplineManager() {
  const disciplines = useDisciplines()
  const setActive = useSetDisciplineActive()
  const [editing, setEditing] = useState<string | null>(null)

  if (disciplines.isPending) return <p role="status">Chargement…</p>
  if (disciplines.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(disciplines.error)}
      </p>
    )
  }

  return (
    <div className="flex flex-col gap-4">
      {disciplines.data.data.length === 0 && (
        <p role="status">Aucune discipline pour le moment.</p>
      )}
      <ul className="flex flex-col gap-3">
        {disciplines.data.data.map((discipline) => (
          <li key={discipline.id} className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span>
                {discipline.name}
                {!discipline.is_active && ' · inactive'}
              </span>
              <span className="flex gap-2">
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() =>
                    setEditing(editing === discipline.id ? null : discipline.id)
                  }
                >
                  Modifier
                </Button>
                <Button
                  size="sm"
                  variant="outline"
                  disabled={setActive.isPending}
                  onClick={() =>
                    setActive.mutate({
                      id: discipline.id,
                      active: !discipline.is_active,
                    })
                  }
                >
                  {discipline.is_active ? 'Désactiver' : 'Activer'}
                </Button>
              </span>
            </div>
            {editing === discipline.id && (
              <DisciplineForm
                discipline={discipline}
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
      <DisciplineForm />
    </div>
  )
}
