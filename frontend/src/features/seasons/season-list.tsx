import { Link } from 'react-router'

import { apiErrorMessage } from '@/features/account/api-error-message'
import { formatDate } from '@/features/seasons/format'
import { useSeasons } from '@/features/seasons/use-seasons'

export function SeasonList() {
  const seasons = useSeasons()

  if (seasons.isPending) return <p role="status">Chargement…</p>
  if (seasons.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(seasons.error)}
      </p>
    )
  }
  if (seasons.data.data.length === 0) {
    return <p role="status">Aucune saison pour le moment.</p>
  }

  return (
    <ul className="flex flex-col gap-2">
      {seasons.data.data.map((season) => (
        <li key={season.id} className="flex flex-wrap justify-between gap-2">
          <Link to={`/saisons/${season.id}`} className="underline">
            {season.name}
          </Link>
          <span className="text-sm">
            {formatDate(season.start_date)} – {formatDate(season.end_date)}
            {!season.is_active && ' · inactive'}
          </span>
        </li>
      ))}
    </ul>
  )
}
