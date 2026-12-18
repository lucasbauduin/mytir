import { TableScroll } from '@/components/ui/table-scroll'
import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import {
  emailStatusLabels,
  emailTypeLabels,
} from '@/features/email-logs/schemas'
import {
  useEmailLogs,
  useRetryEmail,
} from '@/features/email-logs/use-email-logs'

export function EmailLogList() {
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const logs = useEmailLogs(status, page)
  const retry = useRetryEmail()

  return (
    <div className="flex flex-col gap-4">
      <select
        aria-label="Filtrer par statut"
        className="border-input bg-background h-9 w-fit rounded-md border px-3 text-sm"
        value={status}
        onChange={(event) => {
          setStatus(event.target.value)
          setPage(1)
        }}
      >
        <option value="">Tous les statuts</option>
        <option value="PENDING">En attente</option>
        <option value="SENT">Envoyé</option>
        <option value="FAILED">Échec</option>
      </select>
      {retry.isError && <p role="alert">{apiErrorMessage(retry.error)}</p>}
      {logs.isPending && <p>Chargement…</p>}
      {logs.isError && <p role="alert">{apiErrorMessage(logs.error)}</p>}
      {logs.data && logs.data.data.length === 0 && <p>Aucun e-mail.</p>}
      {logs.data && logs.data.data.length > 0 && (
        <TableScroll label="Journal des e-mails">
          <table className="w-full min-w-max text-left text-sm">
            <thead>
              <tr>
                <th>Destinataire</th>
                <th>Sujet</th>
                <th>Type</th>
                <th>Date</th>
                <th>Statut</th>
                <th>Tentatives</th>
                <th>Motif d'échec</th>
                <th>
                  <span className="sr-only">Actions</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {logs.data.data.map((log) => (
                <tr key={log.id} className="border-t">
                  <td>{log.recipient}</td>
                  <td>{log.subject}</td>
                  <td>{emailTypeLabels[log.type] ?? log.type}</td>
                  <td>
                    {log.created_at
                      ? new Date(log.created_at).toLocaleString('fr-FR')
                      : ''}
                  </td>
                  <td>{emailStatusLabels[log.status]}</td>
                  <td>{log.attempt_count}</td>
                  <td>{log.error_message}</td>
                  <td>
                    {log.status === 'FAILED' && (
                      <Button
                        size="sm"
                        variant="outline"
                        disabled={retry.isPending}
                        onClick={() => retry.mutate(log.id)}
                      >
                        Relancer
                      </Button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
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
