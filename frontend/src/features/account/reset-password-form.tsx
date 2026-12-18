import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { Link } from 'react-router'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import {
  resetPasswordSchema,
  type ResetPasswordValues,
} from '@/features/account/schemas'
import { useResetPassword } from '@/features/account/use-account'

export function ResetPasswordForm({
  token,
  email,
}: {
  token: string
  email: string
}) {
  const reset = useResetPassword(token)
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ResetPasswordValues>({
    resolver: zodResolver(resetPasswordSchema),
    defaultValues: { email, password: '', password_confirmation: '' },
  })

  if (reset.isSuccess) {
    return (
      <div role="status" className="flex flex-col gap-4">
        <p>{reset.data.message}</p>
        <Button asChild>
          <Link to="/connexion">Se connecter</Link>
        </Button>
      </div>
    )
  }

  return (
    <form
      onSubmit={(event) => void handleSubmit((v) => reset.mutate(v))(event)}
      noValidate
      className="flex flex-col gap-4"
    >
      {reset.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(reset.error)}
        </p>
      )}
      <FormField
        id="email"
        label="Adresse e-mail"
        type="email"
        autoComplete="username"
        error={errors.email?.message}
        {...register('email')}
      />
      <FormField
        id="password"
        label="Nouveau mot de passe (12 caractères minimum)"
        type="password"
        autoComplete="new-password"
        error={errors.password?.message}
        {...register('password')}
      />
      <FormField
        id="password_confirmation"
        label="Confirmer le mot de passe"
        type="password"
        autoComplete="new-password"
        error={errors.password_confirmation?.message}
        {...register('password_confirmation')}
      />
      <Button type="submit" disabled={reset.isPending}>
        {reset.isPending ? 'Enregistrement…' : 'Enregistrer le mot de passe'}
      </Button>
    </form>
  )
}
