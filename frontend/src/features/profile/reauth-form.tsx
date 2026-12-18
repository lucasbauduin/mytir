import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import { reauthSchema, type ReauthValues } from '@/features/profile/schemas'
import { useReauthenticate } from '@/features/profile/use-profile'

/** Confirmation du mot de passe pour une opération sensible ; `onDone` relance l'opération. */
export function ReauthForm({ onDone }: { onDone: () => void }) {
  const reauth = useReauthenticate()
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ReauthValues>({
    resolver: zodResolver(reauthSchema),
    defaultValues: { password: '' },
  })

  return (
    <form
      onSubmit={(event) =>
        void handleSubmit((v) => reauth.mutate(v, { onSuccess: onDone }))(event)
      }
      noValidate
      aria-label="Confirmation du mot de passe"
      className="flex flex-col gap-4"
    >
      <p role="alert" className="text-sm">
        Cette opération est sensible : confirmez votre mot de passe pour
        continuer.
      </p>
      {reauth.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(reauth.error)}
        </p>
      )}
      <FormField
        id="reauth-password"
        label="Mot de passe"
        type="password"
        autoComplete="current-password"
        error={errors.password?.message}
        {...register('password')}
      />
      <Button type="submit" disabled={reauth.isPending}>
        {reauth.isPending ? 'Vérification…' : 'Confirmer'}
      </Button>
    </form>
  )
}
