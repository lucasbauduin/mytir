import { useCurrentUser } from '@/features/auth/use-auth'
import { AuditLogList } from '@/features/audit-logs/audit-log-list'

export function AuditLogsPage() {
  const { data: user } = useCurrentUser()

  return (
    <main className="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Journal d'audit</h1>
      {user?.role === 'SPORTS_MANAGEMENT' ? (
        <AuditLogList />
      ) : (
        <p role="alert">Cette page est réservée à la gestion sportive.</p>
      )}
    </main>
  )
}
