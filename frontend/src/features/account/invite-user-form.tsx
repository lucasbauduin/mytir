import { zodResolver } from '@hookform/resolvers/zod'
import { useForm, useWatch } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import { inviteSchema, type InviteValues } from '@/features/account/schemas'
import { useInviteUser } from '@/features/account/use-account'

const selectClass =
  'border-input bg-background h-9 w-full rounded-md border px-3 text-sm'

export function InviteUserForm() {
  const invite = useInviteUser()
  const {
    register,
    handleSubmit,
    reset,
    control,
    formState: { errors },
  } = useForm<InviteValues>({
    resolver: zodResolver(inviteSchema),
    defaultValues: {
      first_name: '',
      last_name: '',
      email: '',
      role: 'COMPETITOR',
      license_number: '',
      birth_date: '',
      sex: '',
    },
  })
  const competitor = useWatch({ control, name: 'role' }) === 'COMPETITOR'
  const mark = competitor ? '' : ' (facultatif)'

  const submit = (values: InviteValues) =>
    invite.mutate(values, { onSuccess: () => reset() })

  return (
    <form
      onSubmit={(event) => void handleSubmit(submit)(event)}
      noValidate
      className="flex flex-col gap-4"
    >
      {invite.isSuccess && (
        <p role="status" className="text-sm">
          Invitation envoyée à {invite.data.data.email}.
        </p>
      )}
      {invite.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(invite.error)}
        </p>
      )}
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
        id="email"
        label="Adresse e-mail"
        type="email"
        error={errors.email?.message}
        {...register('email')}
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
      <Button type="submit" disabled={invite.isPending}>
        {invite.isPending ? 'Envoi en cours…' : 'Envoyer l’invitation'}
      </Button>
    </form>
  )
}
