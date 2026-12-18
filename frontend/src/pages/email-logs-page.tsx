import { useCurrentUser } from '@/features/auth/use-auth'
import { EmailLogList } from '@/features/email-logs/email-log-list'

export function EmailLogsPage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-5xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Journal des e-mails</h1>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <EmailLogList />
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
