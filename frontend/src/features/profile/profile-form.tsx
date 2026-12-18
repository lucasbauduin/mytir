import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import type { User } from '@/features/auth/schemas'
import { profileSchema, type ProfileValues } from '@/features/profile/schemas'
import { useUpdateProfile } from '@/features/profile/use-profile'

export function ProfileForm({ user }: { user: User }) {
  const update = useUpdateProfile()
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ProfileValues>({
    resolver: zodResolver(profileSchema),
    defaultValues: {
      first_name: user.first_name,
      last_name: user.last_name,
      phone: user.phone ?? '',
    },
  })

  return (
    <form
      onSubmit={(event) => void handleSubmit((v) => update.mutate(v))(event)}
      noValidate
      className="flex flex-col gap-4"
    >
      {update.isSuccess && <p role="status">Profil mis à jour.</p>}
      {update.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(update.error)}
        </p>
      )}
      <FormField
        id="first_name"
        label="Prénom"
        autoComplete="given-name"
        error={errors.first_name?.message}
        {...register('first_name')}
      />
      <FormField
        id="last_name"
        label="Nom"
        autoComplete="family-name"
        error={errors.last_name?.message}
        {...register('last_name')}
      />
      <FormField
        id="phone"
        label="Téléphone"
        type="tel"
        autoComplete="tel"
        error={errors.phone?.message}
        {...register('phone')}
      />
      <Button type="submit" disabled={update.isPending}>
        {update.isPending ? 'Enregistrement…' : 'Enregistrer'}
      </Button>
    </form>
  )
}
