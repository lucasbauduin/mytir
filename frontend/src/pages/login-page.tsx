import { Link, Navigate, useLocation, useNavigate } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { LoginForm } from '@/features/auth/login-form'
import { useCurrentUser } from '@/features/auth/use-auth'

export function LoginPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const { data: user } = useCurrentUser()
  const from =
    (location.state as { from?: { pathname: string } } | null)?.from
      ?.pathname ?? '/'

  if (user) return <Navigate to={from} replace />

  return (
    <main className="mx-auto flex min-h-screen max-w-md flex-col justify-center gap-6 px-4 py-12">
      <header>
        <h1 className="text-3xl font-bold">MyTir</h1>
        <p className="text-muted-foreground mt-2">
          Connectez-vous à votre espace.
        </p>
      </header>
      <Card>
        <CardTitle>Connexion</CardTitle>
        <CardContent>
          <LoginForm onSuccess={() => void navigate(from, { replace: true })} />
          <p className="mt-4 text-sm">
            <Link to="/mot-de-passe-oublie" className="underline">
              Mot de passe oublié ?
            </Link>
          </p>
        </CardContent>
      </Card>
    </main>
  )
}
