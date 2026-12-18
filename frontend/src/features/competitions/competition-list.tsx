import { useState } from 'react'
import { Link } from 'react-router'

import { apiErrorMessage } from '@/features/account/api-error-message'
import { CompetitionStatusBadge } from '@/features/competitions/competition-status-badge'
import { useCompetitions } from '@/features/competitions/use-competitions'
import { formatDate } from '@/features/seasons/format'

export function CompetitionList({ manager }: { manager: boolean }) {
  const [archived, setArchived] = useState('exclude')
  const competitions = useCompetitions(manager ? { archived } : {})

  return (
    <div className="flex flex-col gap-4">
      {manager && (
        <div className="flex flex-wrap items-center justify-between gap-2">
          <label className="flex items-center gap-2 text-sm">
            Archives
            <select
              value={archived}
              onChange={(event) => setArchived(event.target.value)}
              className="rounded-md border px-2 py-1"
            >
              <option value="exclude">Masquées</option>
              <option value="include">Incluses</option>
              <option value="only">Uniquement</option>
            </select>
          </label>
          <Link to="/competitions/nouvelle" className="text-sm underline">
            Nouvelle compétition
          </Link>
        </div>
      )}
      {competitions.isPending && <p role="status">Chargement…</p>}
      {competitions.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(competitions.error)}
        </p>
      )}
      {competitions.isSuccess && competitions.data.data.length === 0 && (
        <p role="status">Aucune compétition pour le moment.</p>
      )}
      {competitions.isSuccess && (
        <ul className="flex flex-col gap-3">
          {competitions.data.data.map((competition) => (
            <li key={competition.id} className="flex flex-col gap-0.5">
              <Link
                to={`/competitions/${competition.id}`}
                className="font-medium underline"
              >
                {competition.name}
              </Link>
              <span className="text-sm">
                {formatDate(competition.start_date)}
                {competition.end_date !== competition.start_date &&
                  ` au ${formatDate(competition.end_date)}`}
                {' · '}
                {competition.shooting_range.name}
                {' · '}
                <CompetitionStatusBadge status={competition.status} />
                {competition.archived_at && ' · archivée'}
              </span>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
