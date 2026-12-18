import { useState } from 'react'
import { Link } from 'react-router'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import {
  roleLabels,
  statusLabels,
  type UserFilters,
} from '@/features/users/schemas'
import { useUsers } from '@/features/users/use-users'

const selectClass =
  'border-input bg-background h-9 rounded-md border px-3 text-sm'

export function UserList() {
  const [filters, setFilters] = useState<UserFilters>({
    q: '',
    role: '',
    status: '',
    page: 1,
  })
  const users = useUsers(filters)
  const change = (patch: Partial<UserFilters>) =>
    setFilters((current) => ({ ...current, page: 1, ...patch }))

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap gap-2">
        <input
          aria-label="Rechercher"
          placeholder="Nom, e-mail ou licence"
          className="border-input bg-background h-9 rounded-md border px-3 text-sm"
          value={filters.q}
          onChange={(event) => change({ q: event.target.value })}
        />
        <select
          aria-label="Filtrer par rôle"
          className={selectClass}
          value={filters.role}
          onChange={(event) =>
            change({ role: event.target.value as UserFilters['role'] })
          }
        >
          <option value="">Tous les rôles</option>
          <option value="COMPETITOR">Compétiteur</option>
          <option value="SPORTS_MANAGEMENT">Gestion sportive</option>
        </select>
        <select
          aria-label="Filtrer par statut"
          className={selectClass}
          value={filters.status}
          onChange={(event) =>
            change({ status: event.target.value as UserFilters['status'] })
          }
        >
          <option value="">Tous les statuts</option>
          <option value="ACTIVE">Actif</option>
          <option value="INVITED">Invité</option>
          <option value="DISABLED">Désactivé</option>
        </select>
      </div>

      {users.isPending && <p role="status">Chargement…</p>}
      {users.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(users.error)}
        </p>
      )}
      {users.data && users.data.data.length === 0 && (
        <p>Aucun compte ne correspond à la recherche.</p>
      )}
      {users.data && users.data.data.length > 0 && (
        <>
          <ul className="flex flex-col gap-2 text-sm">
            {users.data.data.map((user) => (
              <li key={user.id}>
                <Link to={`/comptes/${user.id}`} className="underline">
                  {user.last_name} {user.first_name}
                </Link>
                {' · '}
                {roleLabels[user.role]} · {statusLabels[user.status]}
                {user.license_number ? ` · licence ${user.license_number}` : ''}
              </li>
            ))}
          </ul>
          <div className="flex flex-wrap items-center gap-4 text-sm">
            <Button
              variant="outline"
              size="sm"
              disabled={filters.page <= 1}
              onClick={() => setFilters({ ...filters, page: filters.page - 1 })}
            >
              Précédent
            </Button>
            <span>
              Page {users.data.meta.current_page} / {users.data.meta.last_page}
            </span>
            <Button
              variant="outline"
              size="sm"
              disabled={filters.page >= users.data.meta.last_page}
              onClick={() => setFilters({ ...filters, page: filters.page + 1 })}
            >
              Suivant
            </Button>
          </div>
        </>
      )}
    </div>
  )
}
