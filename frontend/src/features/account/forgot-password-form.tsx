import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import {
  forgotPasswordSchema,
  type ForgotPasswordValues,
} from '@/features/account/schemas'
import { useForgotPassword } from '@/features/account/use-account'

export function ForgotPasswordForm() {
  const forgot = useForgotPassword()
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ForgotPasswordValues>({
    resolver: zodResolver(forgotPasswordSchema),
    defaultValues: { email: '' },
  })

  if (forgot.isSuccess) {
    return <p role="status">{forgot.data.message}</p>
  }

  return (
    <form
      onSubmit={(event) => void handleSubmit((v) => forgot.mutate(v))(event)}
      noValidate
      className="flex flex-col gap-4"
    >
      {forgot.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(forgot.error)}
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
      <Button type="submit" disabled={forgot.isPending}>
        {forgot.isPending ? 'Envoi en cours…' : 'Recevoir un lien'}
      </Button>
    </form>
  )
}
