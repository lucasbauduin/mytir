import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { Link } from 'react-router'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import { activateSchema, type ActivateValues } from '@/features/account/schemas'
import { useActivate } from '@/features/account/use-account'

export function ActivationForm({ token }: { token: string }) {
  const activate = useActivate(token)
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ActivateValues>({
    resolver: zodResolver(activateSchema),
    defaultValues: { password: '', password_confirmation: '' },
  })

  if (activate.isSuccess) {
    return (
      <div role="status" className="flex flex-col gap-4">
        <p>Votre compte est activé. Vous pouvez maintenant vous connecter.</p>
        <Button asChild>
          <Link to="/connexion">Se connecter</Link>
        </Button>
      </div>
    )
  }

  return (
    <form
      onSubmit={(event) => void handleSubmit((v) => activate.mutate(v))(event)}
      noValidate
      className="flex flex-col gap-4"
    >
      {activate.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(activate.error)}
        </p>
      )}
      <FormField
        id="password"
        label="Mot de passe (12 caractères minimum)"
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
      <Button type="submit" disabled={activate.isPending}>
        {activate.isPending ? 'Activation en cours…' : 'Activer mon compte'}
      </Button>
    </form>
  )
}
