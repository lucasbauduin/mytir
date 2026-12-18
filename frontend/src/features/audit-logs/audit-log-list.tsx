import { TableScroll } from '@/components/ui/table-scroll'
import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import {
  emptyAuditFilters,
  formatAuditDate,
  type AuditFilters,
  type AuditLog,
} from '@/features/audit-logs/schemas'
import {
  useAuditActions,
  useAuditLogs,
} from '@/features/audit-logs/use-audit-logs'

const inputClass =
  'border-input bg-background h-9 rounded-md border px-3 text-sm'

function actorLabel(log: AuditLog) {
  return log.actor
    ? `${log.actor.first_name} ${log.actor.last_name}`
    : 'Système'
}

function ValuesBlock({
  title,
  values,
}: {
  title: string
  values: AuditLog['old_values']
}) {
  return (
    <div>
      <h3 className="font-semibold">{title}</h3>
      {values === null ? (
        <p>—</p>
      ) : (
        <pre className="bg-muted overflow-x-auto rounded p-2 text-xs">
          {JSON.stringify(values, null, 2)}
        </pre>
      )}
    </div>
  )
}

export function AuditLogList() {
  const [draft, setDraft] = useState<AuditFilters>(emptyAuditFilters)
  const [filters, setFilters] = useState<AuditFilters>(emptyAuditFilters)
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<AuditLog | null>(null)
  const logs = useAuditLogs(filters, page)
  const actions = useAuditActions()

  const set = (field: keyof AuditFilters) => (value: string) =>
    setDraft((current) => ({ ...current, [field]: value }))

  return (
    <div className="flex flex-col gap-4">
      <form
        className="flex flex-wrap items-end gap-3"
        onSubmit={(event) => {
          event.preventDefault()
          setFilters(draft)
          setPage(1)
          setSelected(null)
        }}
      >
        <label className="flex flex-col gap-1 text-sm">
          Acteur
          <input
            className={inputClass}
            placeholder="Identifiant ou « system »"
            value={draft.actor}
            onChange={(event) => set('actor')(event.target.value)}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          Action
          <select
            className={inputClass}
            value={draft.action}
            onChange={(event) => set('action')(event.target.value)}
          >
            <option value="">Toutes les actions</option>
            {actions.data?.data.map((action) => (
              <option key={action} value={action}>
                {action}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1 text-sm">
          Type de cible
          <input
            className={inputClass}
            value={draft.entityType}
            onChange={(event) => set('entityType')(event.target.value)}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          Identifiant de cible
          <input
            className={inputClass}
            value={draft.entityId}
            onChange={(event) => set('entityId')(event.target.value)}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          Du
          <input
            type="date"
            className={inputClass}
            value={draft.from}
            onChange={(event) => set('from')(event.target.value)}
          />
        </label>
        <label className="flex flex-col gap-1 text-sm">
          Au
          <input
            type="date"
            className={inputClass}
            value={draft.to}
            onChange={(event) => set('to')(event.target.value)}
          />
        </label>
        <Button type="submit">Filtrer</Button>
        <Button
          type="button"
          variant="outline"
          onClick={() => {
            setDraft(emptyAuditFilters)
            setFilters(emptyAuditFilters)
            setPage(1)
            setSelected(null)
          }}
        >
          Réinitialiser
        </Button>
      </form>
      {logs.isPending && <p>Chargement…</p>}
      {logs.isError && <p role="alert">{apiErrorMessage(logs.error)}</p>}
      {logs.data && logs.data.data.length === 0 && (
        <p>Aucune entrée dans le journal.</p>
      )}
      {logs.data && logs.data.data.length > 0 && (
        <TableScroll label="Journal d'audit">
          <table className="w-full min-w-max text-left text-sm">
            <thead>
              <tr>
                <th>Date et heure</th>
                <th>Acteur</th>
                <th>Action</th>
                <th>Cible</th>
                <th>Description</th>
                <th>
                  <span className="sr-only">Détail</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {logs.data.data.map((log) => (
                <tr key={log.id} className="border-t">
                  <td>{formatAuditDate(log.created_at)}</td>
                  <td>{actorLabel(log)}</td>
                  <td>{log.action}</td>
                  <td>
                    {log.entity_type} {log.entity_id}
                  </td>
                  <td>{log.description}</td>
                  <td>
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => setSelected(log)}
                    >
                      Détail
                    </Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
      {selected && (
        <section
          aria-label="Détail de l'entrée"
          className="flex flex-col gap-3 rounded-md border p-4"
        >
          <h2 className="text-xl font-semibold">{selected.action}</h2>
          <p>
            {formatAuditDate(selected.created_at)} — {actorLabel(selected)}
          </p>
          <p>{selected.description}</p>
          <p>
            Cible : {selected.entity_type} {selected.entity_id}
          </p>
          <ValuesBlock title="Anciennes valeurs" values={selected.old_values} />
          <ValuesBlock title="Nouvelles valeurs" values={selected.new_values} />
          <Button
            className="w-fit"
            variant="outline"
            size="sm"
            onClick={() => setSelected(null)}
          >
            Fermer
          </Button>
        </section>
      )}
      {logs.data && logs.data.meta.last_page > 1 && (
        <div className="flex flex-wrap items-center gap-3">
          <Button
            variant="outline"
            size="sm"
            disabled={page <= 1}
            onClick={() => setPage(page - 1)}
          >
            Précédent
          </Button>
          <span>
            Page {logs.data.meta.current_page} / {logs.data.meta.last_page}
          </span>
          <Button
            variant="outline"
            size="sm"
            disabled={page >= logs.data.meta.last_page}
            onClick={() => setPage(page + 1)}
          >
            Suivant
          </Button>
        </div>
      )}
    </div>
  )
}
