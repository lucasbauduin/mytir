import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import type { User } from '@/features/auth/schemas'
import { statusLabels } from '@/features/users/schemas'
import { useChangeUserStatus } from '@/features/users/use-users'

export function UserStatusActions({ user }: { user: User }) {
  const change = useChangeUserStatus(user.id)
  const [confirming, setConfirming] = useState(false)

  return (
    <div className="flex flex-col gap-3">
      <p>
        Statut : <strong>{statusLabels[user.status]}</strong>
      </p>
      {change.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(change.error)}
        </p>
      )}
      {user.status === 'ACTIVE' && !confirming && (
        <Button variant="outline" onClick={() => setConfirming(true)}>
          Désactiver le compte
        </Button>
      )}
      {user.status === 'ACTIVE' && confirming && (
        <div className="flex flex-col gap-2 text-sm">
          <p>
            Le compte ne pourra plus se connecter et ses sessions seront
            révoquées. Confirmer la désactivation ?
          </p>
          <div className="flex flex-wrap gap-2">
            <Button
              disabled={change.isPending}
              onClick={() =>
                change.mutate('deactivate', {
                  onSettled: () => setConfirming(false),
                })
              }
            >
              Confirmer la désactivation
            </Button>
            <Button variant="outline" onClick={() => setConfirming(false)}>
              Annuler
            </Button>
          </div>
        </div>
      )}
      {user.status === 'DISABLED' && (
        <Button
          disabled={change.isPending}
          onClick={() => change.mutate('reactivate')}
        >
          Réactiver le compte
        </Button>
      )}
    </div>
  )
}
