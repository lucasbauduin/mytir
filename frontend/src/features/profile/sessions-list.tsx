import { Button } from '@/components/ui/button'
import {
  apiErrorMessage,
  isReauthRequired,
} from '@/features/account/api-error-message'
import { ReauthForm } from '@/features/profile/reauth-form'
import {
  useRevokeOtherSessions,
  useRevokeSession,
  useSessions,
} from '@/features/profile/use-profile'

const dateFormat = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeStyle: 'short',
})

export function SessionsList() {
  const sessions = useSessions()
  const revoke = useRevokeSession()
  const revokeOthers = useRevokeOtherSessions()

  if (sessions.isPending) return <p role="status">Chargement…</p>
  if (sessions.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(sessions.error)}
      </p>
    )
  }

  if (revokeOthers.isError && isReauthRequired(revokeOthers.error)) {
    return <ReauthForm onDone={() => revokeOthers.mutate()} />
  }

  const items = sessions.data.data
  const others = items.filter((s) => !s.current)

  return (
    <div className="flex flex-col gap-4">
      {(revoke.isError || revokeOthers.isError) && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(revoke.error ?? revokeOthers.error)}
        </p>
      )}
      {revokeOthers.isSuccess && (
        <p role="status">
          {revokeOthers.data.revoked} session(s) déconnectée(s).
        </p>
      )}
      <ul className="flex flex-col gap-3">
        {items.map((s) => (
          <li
            key={s.id}
            className="flex flex-wrap items-center justify-between gap-4 text-sm"
          >
            <span>
              <strong>{s.device_label}</strong>
              {s.current && ' (session actuelle)'}
              <br />
              {s.ip_address ?? 'IP inconnue'} · dernière activité le{' '}
              {dateFormat.format(new Date(s.last_activity_at))}
            </span>
            {!s.current && (
              <Button
                variant="outline"
                size="sm"
                disabled={revoke.isPending}
                onClick={() => revoke.mutate(s.id)}
              >
                Révoquer
              </Button>
            )}
          </li>
        ))}
      </ul>
      {others.length > 0 && (
        <Button
          variant="outline"
          disabled={revokeOthers.isPending}
          onClick={() => revokeOthers.mutate()}
        >
          Déconnecter toutes les autres sessions
        </Button>
      )}
    </div>
  )
}
