import { Link } from 'react-router'

import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { useCurrentUser } from '@/features/auth/use-auth'
import { CategoryDisplay } from '@/features/seasons/category-display'
import { ChangePasswordForm } from '@/features/profile/change-password-form'
import { EmailChangeForm } from '@/features/profile/email-change-form'
import { ProfileForm } from '@/features/profile/profile-form'

export function ProfilePage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Mon profil</h1>
      {user && (
        <>
          <Card>
            <CardTitle>Informations personnelles</CardTitle>
            <CardContent>
              <p className="mb-4 text-sm">
                Adresse e-mail : {user.email}
                {user.license_number && ` · Licence : ${user.license_number}`}
              </p>
              <CategoryDisplay category={user.category} />
              <ProfileForm key={user.id} user={user} />
            </CardContent>
          </Card>
          <Card>
            <CardTitle>Adresse e-mail</CardTitle>
            <CardContent>
              <EmailChangeForm pendingEmail={user.pending_email} />
            </CardContent>
          </Card>
          <Card>
            <CardTitle>Mot de passe</CardTitle>
            <CardContent>
              <ChangePasswordForm />
            </CardContent>
          </Card>
        </>
      )}
      <p className="text-sm">
        <Link to="/sessions" className="underline">
          Mes sessions
        </Link>
        {' · '}
        <Link to="/historique-connexions" className="underline">
          Historique de mes connexions
        </Link>
      </p>
    </main>
  )
}
