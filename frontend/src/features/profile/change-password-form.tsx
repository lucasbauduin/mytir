import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import {
  changePasswordSchema,
  type ChangePasswordValues,
} from '@/features/profile/schemas'
import { useChangePassword } from '@/features/profile/use-profile'

export function ChangePasswordForm() {
  const change = useChangePassword()
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<ChangePasswordValues>({
    resolver: zodResolver(changePasswordSchema),
    defaultValues: {
      current_password: '',
      password: '',
      password_confirmation: '',
    },
  })

  return (
    <form
      onSubmit={(event) =>
        void handleSubmit((v) =>
          change.mutate(v, { onSuccess: () => reset() }),
        )(event)
      }
      noValidate
      className="flex flex-col gap-4"
    >
      {change.isSuccess && <p role="status">{change.data.message}</p>}
      {change.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(change.error)}
        </p>
      )}
      <FormField
        id="current_password"
        label="Mot de passe actuel"
        type="password"
        autoComplete="current-password"
        error={errors.current_password?.message}
        {...register('current_password')}
      />
      <FormField
        id="new_password"
        label="Nouveau mot de passe"
        type="password"
        autoComplete="new-password"
        error={errors.password?.message}
        {...register('password')}
      />
      <FormField
        id="new_password_confirmation"
        label="Confirmation du nouveau mot de passe"
        type="password"
        autoComplete="new-password"
        error={errors.password_confirmation?.message}
        {...register('password_confirmation')}
      />
      <Button type="submit" disabled={change.isPending}>
        {change.isPending ? 'Enregistrement…' : 'Changer le mot de passe'}
      </Button>
    </form>
  )
}
