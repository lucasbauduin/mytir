import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import {
  loginSchema,
  type LoginValues,
  type User,
} from '@/features/auth/schemas'
import { useLogin } from '@/features/auth/use-auth'
import { ApiError } from '@/services/api'

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 429) {
      const minutes = error.retryAfter ? Math.ceil(error.retryAfter / 60) : null
      return minutes
        ? `Trop de tentatives. Réessayez dans ${minutes} minute${minutes > 1 ? 's' : ''}.`
        : 'Trop de tentatives. Réessayez plus tard.'
    }
    if (error.status === 422) return 'Identifiants incorrects.'
  }
  return 'Connexion impossible pour le moment. Réessayez plus tard.'
}

export function LoginForm({ onSuccess }: { onSuccess: (user: User) => void }) {
  const login = useLogin()
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: '', password: '' },
  })

  const submit = (values: LoginValues) => login.mutate(values, { onSuccess })

  return (
    <form
      onSubmit={(event) => void handleSubmit(submit)(event)}
      noValidate
      className="flex flex-col gap-4"
    >
      {login.isError && (
        <p role="alert" className="text-destructive text-sm">
          {errorMessage(login.error)}
        </p>
      )}

      <div className="flex flex-col gap-1.5">
        <label htmlFor="email" className="text-sm font-medium">
          Adresse e-mail
        </label>
        <Input
          id="email"
          type="email"
          autoComplete="username"
          aria-invalid={errors.email ? true : undefined}
          aria-describedby={errors.email ? 'email-error' : undefined}
          {...register('email')}
        />
        {errors.email && (
          <p id="email-error" className="text-destructive text-sm">
            {errors.email.message}
          </p>
        )}
      </div>

      <div className="flex flex-col gap-1.5">
        <label htmlFor="password" className="text-sm font-medium">
          Mot de passe
        </label>
        <Input
          id="password"
          type="password"
          autoComplete="current-password"
          aria-invalid={errors.password ? true : undefined}
          aria-describedby={errors.password ? 'password-error' : undefined}
          {...register('password')}
        />
        {errors.password && (
          <p id="password-error" className="text-destructive text-sm">
            {errors.password.message}
          </p>
        )}
      </div>

      <Button type="submit" disabled={login.isPending}>
        {login.isPending ? 'Connexion en cours…' : 'Se connecter'}
      </Button>
    </form>
  )
}
