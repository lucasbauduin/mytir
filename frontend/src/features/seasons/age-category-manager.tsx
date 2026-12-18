import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import {
  ageCategoryFormSchema,
  type AgeCategory,
  type AgeCategoryFormValues,
} from '@/features/seasons/schemas'
import {
  useAgeCategories,
  useSaveAgeCategory,
} from '@/features/seasons/use-seasons'

function CategoryForm({
  category,
  onSaved,
}: {
  category?: AgeCategory
  onSaved?: () => void
}) {
  const save = useSaveAgeCategory(category?.id)
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<AgeCategoryFormValues>({
    resolver: zodResolver(ageCategoryFormSchema),
    defaultValues: { name: category?.name ?? '' },
  })

  return (
    <form
      onSubmit={handleSubmit((values) =>
        save.mutate(values, {
          onSuccess: () => {
            if (!category) reset()
            onSaved?.()
          },
        }),
      )}
      className="flex flex-col gap-2"
      noValidate
    >
      <FormField
        id={`category-name-${category?.id ?? 'new'}`}
        label={category ? 'Nom de la catégorie' : 'Nouvelle catégorie'}
        error={errors.name?.message}
        {...register('name')}
      />
      {save.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(save.error)}
        </p>
      )}
      <Button type="submit" disabled={save.isPending}>
        {category ? 'Renommer' : 'Ajouter'}
      </Button>
    </form>
  )
}

export function AgeCategoryManager() {
  const categories = useAgeCategories()
  const [editing, setEditing] = useState<string | null>(null)

  if (categories.isPending) return <p role="status">Chargement…</p>
  if (categories.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(categories.error)}
      </p>
    )
  }

  return (
    <div className="flex flex-col gap-4">
      {categories.data.data.length === 0 && (
        <p role="status">Aucune catégorie pour le moment.</p>
      )}
      <ul className="flex flex-col gap-3">
        {categories.data.data.map((category) => (
          <li key={category.id} className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span>{category.name}</span>
              <Button
                size="sm"
                variant="outline"
                onClick={() =>
                  setEditing(editing === category.id ? null : category.id)
                }
              >
                Modifier
              </Button>
            </div>
            {editing === category.id && (
              <CategoryForm
                category={category}
                onSaved={() => setEditing(null)}
              />
            )}
          </li>
        ))}
      </ul>
      <CategoryForm />
    </div>
  )
}
