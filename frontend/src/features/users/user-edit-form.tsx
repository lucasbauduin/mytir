import { zodResolver } from '@hookform/resolvers/zod'
import { useForm, useWatch } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import type { User } from '@/features/auth/schemas'
import { userEditSchema, type UserEditValues } from '@/features/users/schemas'
import { useUpdateManagedUser } from '@/features/users/use-users'

const selectClass =
  'border-input bg-background h-9 w-full rounded-md border px-3 text-sm'

export function UserEditForm({ user }: { user: User }) {
  const update = useUpdateManagedUser(user.id)
  const {
    register,
    handleSubmit,
    control,
    formState: { errors },
  } = useForm<UserEditValues>({
    resolver: zodResolver(userEditSchema),
    defaultValues: {
      first_name: user.first_name,
      last_name: user.last_name,
      phone: user.phone ?? '',
      role: user.role,
      license_number: user.license_number ?? '',
      birth_date: user.birth_date ?? '',
      sex: user.sex ?? '',
    },
  })
  const competitor = useWatch({ control, name: 'role' }) === 'COMPETITOR'
  const mark = competitor ? '' : ' (facultatif)'

  return (
    <form
      onSubmit={(event) =>
        void handleSubmit((values) => update.mutate(values))(event)
      }
      noValidate
      className="flex flex-col gap-4"
    >
      {update.isSuccess && <p role="status">Compte mis à jour.</p>}
      {update.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(update.error)}
        </p>
      )}
      <p className="text-sm">Adresse e-mail : {user.email}</p>
      <FormField
        id="first_name"
        label="Prénom"
        error={errors.first_name?.message}
        {...register('first_name')}
      />
      <FormField
        id="last_name"
        label="Nom"
        error={errors.last_name?.message}
        {...register('last_name')}
      />
      <FormField
        id="phone"
        label="Téléphone"
        type="tel"
        error={errors.phone?.message}
        {...register('phone')}
      />
      <FormField id="role" label="Rôle">
        <select id="role" className={selectClass} {...register('role')}>
          <option value="COMPETITOR">Compétiteur</option>
          <option value="SPORTS_MANAGEMENT">Gestion sportive</option>
        </select>
      </FormField>
      <FormField
        id="license_number"
        label={`Numéro de licence FFTir${mark}`}
        error={errors.license_number?.message}
        {...register('license_number')}
      />
      <FormField
        id="birth_date"
        label={`Date de naissance${mark}`}
        type="date"
        error={errors.birth_date?.message}
        {...register('birth_date')}
      />
      <FormField id="sex" label={`Sexe${mark}`} error={errors.sex?.message}>
        <select id="sex" className={selectClass} {...register('sex')}>
          <option value="">—</option>
          <option value="M">Masculin</option>
          <option value="F">Féminin</option>
        </select>
      </FormField>
      <Button type="submit" disabled={update.isPending}>
        {update.isPending ? 'Enregistrement…' : 'Enregistrer'}
      </Button>
    </form>
  )
}
