import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import {
  ruleFormSchema,
  sexLabels,
  type CategoryRule,
  type RuleFormValues,
} from '@/features/seasons/schemas'
import { useAgeCategories, useSaveRule } from '@/features/seasons/use-seasons'

const selectClass =
  'border-input bg-background h-9 w-full rounded-md border px-3 text-sm'

export function RuleForm({
  seasonId,
  rule,
  onSaved,
}: {
  seasonId: string
  rule?: CategoryRule
  onSaved?: () => void
}) {
  const categories = useAgeCategories()
  const save = useSaveRule(seasonId, rule?.id)
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<RuleFormValues>({
    resolver: zodResolver(ruleFormSchema),
    defaultValues: {
      age_category_id: rule?.age_category.id ?? '',
      code: rule?.code ?? '',
      sex: rule?.sex ?? 'M',
      min_birth_date: rule?.min_birth_date ?? '',
      max_birth_date: rule?.max_birth_date ?? '',
    },
  })

  const onSubmit = handleSubmit((values) =>
    save.mutate(values, {
      onSuccess: () => {
        if (!rule) reset()
        onSaved?.()
      },
    }),
  )

  return (
    <form onSubmit={onSubmit} className="flex flex-col gap-3" noValidate>
      <FormField
        id="rule-category"
        label="Catégorie"
        error={errors.age_category_id?.message}
      >
        <select
          id="rule-category"
          className={selectClass}
          {...register('age_category_id')}
        >
          <option value="">Choisir…</option>
          {categories.data?.data.map((category) => (
            <option key={category.id} value={category.id}>
              {category.name}
            </option>
          ))}
        </select>
      </FormField>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <FormField
          id="rule-code"
          label="Code FFTir"
          error={errors.code?.message}
          {...register('code')}
        />
        <FormField id="rule-sex" label="Sexe">
          <select id="rule-sex" className={selectClass} {...register('sex')}>
            <option value="M">{sexLabels.M}</option>
            <option value="F">{sexLabels.F}</option>
          </select>
        </FormField>
        <FormField
          id="rule-min"
          label="Né à partir du (inclus, vide = sans borne)"
          type="date"
          error={errors.min_birth_date?.message}
          {...register('min_birth_date')}
        />
        <FormField
          id="rule-max"
          label="Né jusqu’au (inclus, vide = sans borne)"
          type="date"
          error={errors.max_birth_date?.message}
          {...register('max_birth_date')}
        />
      </div>
      {save.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(save.error)}
        </p>
      )}
      <Button type="submit" disabled={save.isPending}>
        {rule ? 'Enregistrer la règle' : 'Ajouter la règle'}
      </Button>
    </form>
  )
}
