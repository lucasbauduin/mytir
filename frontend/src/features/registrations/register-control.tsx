import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { registrationErrorMessage } from '@/features/registrations/registration-errors'
import { useRegister } from '@/features/registrations/use-registrations'
import { useUsers } from '@/features/users/use-users'

function ManagerRegister({ seriesId }: { seriesId: string }) {
  const [query, setQuery] = useState('')
  const [userId, setUserId] = useState('')
  const register = useRegister(seriesId)
  const users = useUsers({
    q: query,
    role: 'COMPETITOR',
    status: 'ACTIVE',
    page: 1,
  })

  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-2">
        <input
          aria-label="Rechercher un compétiteur"
          placeholder="Nom, e-mail ou licence"
          className="border-input bg-background h-9 rounded-md border px-3 text-sm"
          value={query}
          onChange={(event) => {
            setQuery(event.target.value)
            setUserId('')
          }}
        />
        <select
          aria-label="Compétiteur à inscrire"
          className="border-input bg-background h-9 rounded-md border px-3 text-sm"
          value={userId}
          onChange={(event) => setUserId(event.target.value)}
        >
          <option value="">Choisir un compétiteur</option>
          {users.data?.data.map((user) => (
            <option key={user.id} value={user.id}>
              {user.last_name} {user.first_name}
            </option>
          ))}
        </select>
        <Button
          type="button"
          variant="outline"
          disabled={!userId || register.isPending}
          onClick={() =>
            register.mutate(userId, { onSuccess: () => setUserId('') })
          }
        >
          {register.isPending ? 'Inscription…' : 'Inscrire'}
        </Button>
      </div>
      {register.isError && (
        <p role="alert" className="text-destructive text-sm">
          {registrationErrorMessage(register.error)}
        </p>
      )}
      {register.isSuccess && <p role="status">Inscription enregistrée.</p>}
    </div>
  )
}

function SelfRegister({
  seriesId,
  registered,
}: {
  seriesId: string
  registered: boolean
}) {
  const register = useRegister(seriesId)

  if (registered || register.isSuccess) {
    return <strong className="text-sm">Vous êtes inscrit à cette série.</strong>
  }
  return (
    <div className="flex flex-col gap-2">
      <div>
        <Button
          type="button"
          disabled={register.isPending}
          onClick={() => register.mutate(undefined)}
        >
          {register.isPending ? 'Inscription…' : 'S’inscrire'}
        </Button>
      </div>
      {register.isError && (
        <p role="alert" className="text-destructive text-sm">
          {registrationErrorMessage(register.error)}
        </p>
      )}
    </div>
  )
}

export function RegisterControl({
  seriesId,
  manager,
  registered,
}: {
  seriesId: string
  manager: boolean
  registered: boolean
}) {
  return manager ? (
    <ManagerRegister seriesId={seriesId} />
  ) : (
    <SelfRegister seriesId={seriesId} registered={registered} />
  )
}
