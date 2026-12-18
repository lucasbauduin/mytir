import { CompetitionStatusBadge } from '@/features/competitions/competition-status-badge'
import { type Competition } from '@/features/competitions/schemas'
import { formatDate } from '@/features/seasons/format'

export function CompetitionDetails({
  competition,
}: {
  competition: Competition
}) {
  const { shooting_range: range } = competition

  return (
    <dl className="flex flex-col gap-2 text-sm">
      <div>
        <dt className="font-medium">Statut</dt>
        <dd>
          <CompetitionStatusBadge status={competition.status} />
          {competition.archived_at && ' (archivée)'}
        </dd>
      </div>
      <div>
        <dt className="font-medium">Dates</dt>
        <dd>
          Du {formatDate(competition.start_date)} au{' '}
          {formatDate(competition.end_date)}
        </dd>
      </div>
      <div>
        <dt className="font-medium">Saison</dt>
        <dd>{competition.season.name}</dd>
      </div>
      <div>
        <dt className="font-medium">Stand</dt>
        <dd>
          {range.name} — {range.address}, {range.postal_code} {range.city}
          {!range.is_active && ' (inactif)'}
        </dd>
      </div>
      <div>
        <dt className="font-medium">Disciplines</dt>
        <dd>
          {competition.disciplines.length === 0
            ? 'Aucune discipline'
            : competition.disciplines
                .map((d) => d.name + (d.is_active ? '' : ' (inactive)'))
                .join(', ')}
        </dd>
      </div>
      {competition.description && (
        <div>
          <dt className="font-medium">Description</dt>
          <dd>{competition.description}</dd>
        </div>
      )}
    </dl>
  )
}
