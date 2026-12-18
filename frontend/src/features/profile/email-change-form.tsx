import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import {
  apiErrorMessage,
  isReauthRequired,
} from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import { ReauthForm } from '@/features/profile/reauth-form'
import {
  emailChangeSchema,
  type EmailChangeValues,
} from '@/features/profile/schemas'
import { useRequestEmailChange } from '@/features/profile/use-profile'

export function EmailChangeForm({
  pendingEmail,
}: {
  pendingEmail?: string | null
}) {
  const request = useRequestEmailChange()
  const [lastValues, setLastValues] = useState<EmailChangeValues | null>(null)
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<EmailChangeValues>({
    resolver: zodResolver(emailChangeSchema),
    defaultValues: { email: '' },
  })

  if (request.isError && isReauthRequired(request.error) && lastValues) {
    return <ReauthForm onDone={() => request.mutate(lastValues)} />
  }

  return (
    <form
      onSubmit={(event) =>
        void handleSubmit((v) => {
          setLastValues(v)
          request.mutate(v)
        })(event)
      }
      noValidate
      className="flex flex-col gap-4"
    >
      {pendingEmail && !request.isSuccess && (
        <p role="status" className="text-sm">
          Changement en attente de validation vers {pendingEmail}. Votre adresse
          actuelle reste active.
        </p>
      )}
      {request.isSuccess && <p role="status">{request.data.message}</p>}
      {request.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(request.error)}
        </p>
      )}
      <FormField
        id="new_email"
        label="Nouvelle adresse e-mail"
        type="email"
        autoComplete="email"
        error={errors.email?.message}
        {...register('email')}
      />
      <Button type="submit" disabled={request.isPending}>
        {request.isPending ? 'Envoi en cours…' : 'Changer d’adresse e-mail'}
      </Button>
    </form>
  )
}
