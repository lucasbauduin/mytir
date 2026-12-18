import { TableScroll } from '@/components/ui/table-scroll'
import { useState } from 'react'

import { apiErrorMessage } from '@/features/account/api-error-message'
import { useStats } from '@/features/stats/use-stats'

function Card({
  label,
  value,
  detail,
}: {
  label: string
  value: string
  detail?: string
}) {
  return (
    <div className="rounded-md border p-4">
      <dt className="text-muted-foreground text-sm">{label}</dt>
      <dd className="text-3xl font-bold">{value}</dd>
      {detail && <p className="text-muted-foreground text-sm">{detail}</p>}
    </div>
  )
}

export function StatsDashboard() {
  const [seasonId, setSeasonId] = useState('')
  const stats = useStats(seasonId)

  if (stats.isPending) return <p>Chargement…</p>
  if (stats.isError) return <p role="alert">{apiErrorMessage(stats.error)}</p>

  const data = stats.data
  const season = data.season
  const empty =
    data.competitors.active + data.competitors.disabled === 0 &&
    data.seasons_activity.length === 0

  if (empty) return <p>Aucune donnée statistique pour le moment.</p>

  return (
    <div className="flex flex-col gap-6">
      <label className="flex flex-col gap-1 text-sm">
        Saison
        <select
          className="border-input bg-background h-9 w-fit rounded-md border px-3 text-sm"
          value={season?.id ?? ''}
          onChange={(event) => setSeasonId(event.target.value)}
        >
          {season === null && <option value="">Aucune saison en cours</option>}
          {data.seasons_activity.map((row) => (
            <option key={row.season.id} value={row.season.id}>
              {row.season.name}
              {row.season.is_active ? '' : ' (inactive)'}
            </option>
          ))}
        </select>
      </label>
      {season === null && (
        <p>
          Aucune saison ne couvre la date du jour : choisissez une saison pour
          consulter ses indicateurs.
        </p>
      )}

      <section aria-labelledby="stats-club" className="flex flex-col gap-3">
        <h2 id="stats-club" className="text-xl font-semibold">
          Compétiteurs (situation actuelle)
        </h2>
        <dl className="grid gap-4 sm:grid-cols-2">
          <Card
            label="Compétiteurs actifs"
            value={String(data.competitors.active)}
          />
          <Card
            label="Compétiteurs désactivés"
            value={String(data.competitors.disabled)}
          />
        </dl>
      </section>

      {season && (
        <section aria-labelledby="stats-season" className="flex flex-col gap-3">
          <h2 id="stats-season" className="text-xl font-semibold">
            Saison {season.name}
          </h2>
          <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Card
              label="Compétitions organisées"
              value={String(data.competitions.organized)}
              detail={`${data.competitions.cancelled} annulée(s)`}
            />
            <Card
              label="Participations effectives"
              value={String(data.participations.total)}
              detail={`${data.participations.distinct_competitors} compétiteur(s) distinct(s)`}
            />
            <Card
              label="Inscriptions"
              value={String(data.registrations.total)}
              detail={`${data.registrations.confirmed} confirmée(s), ${data.registrations.cancelled} annulée(s)`}
            />
            <Card
              label="Taux moyen de remplissage"
              value={
                data.fill_rate.average_percent === null
                  ? '—'
                  : `${data.fill_rate.average_percent.toLocaleString('fr-FR')} %`
              }
              detail={`${data.fill_rate.series_count} série(s) prise(s) en compte`}
            />
          </dl>
        </section>
      )}

      <section aria-labelledby="stats-activity" className="flex flex-col gap-3">
        <h2 id="stats-activity" className="text-xl font-semibold">
          Activité par saison
        </h2>
        <TableScroll label="Activité par saison">
          <table className="w-full min-w-max text-left text-sm">
            <caption className="sr-only">
              Compétitions, inscriptions et participations par saison
            </caption>
            <thead>
              <tr>
                <th scope="col">Saison</th>
                <th scope="col">Compétitions</th>
                <th scope="col">Inscriptions</th>
                <th scope="col">Participations</th>
              </tr>
            </thead>
            <tbody>
              {data.seasons_activity.map((row) => (
                <tr key={row.season.id} className="border-t">
                  <th scope="row">{row.season.name}</th>
                  <td>{row.competitions}</td>
                  <td>{row.registrations}</td>
                  <td>{row.participations}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      </section>
    </div>
  )
}
