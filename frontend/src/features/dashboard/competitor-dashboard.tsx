import type { ReactNode } from 'react'
import { Link } from 'react-router'

import { apiErrorMessage } from '@/features/account/api-error-message'
import { reminderLabels, type Dashboard } from '@/features/dashboard/schemas'
import { useDashboard } from '@/features/dashboard/use-dashboard'
import { formatDate } from '@/features/seasons/format'

const dateTime = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeStyle: 'short',
  timeZone: 'Europe/Paris',
})

const categoryReasons: Record<string, string> = {
  no_season: 'Aucune saison ne couvre la date du jour.',
  missing_data:
    'Votre date de naissance ou votre sexe n’est pas renseigné : la catégorie ne peut pas être calculée.',
  no_matching_rule:
    'Aucune règle de catégorie ne correspond à votre profil pour cette saison.',
}

type Series = Dashboard['registrations'][number]['series']

function when(series: Series) {
  return `${formatDate(series.date)} · ${series.start_time}–${series.end_time}`
}

function Block({
  id,
  title,
  children,
}: {
  id: string
  title: string
  children: ReactNode
}) {
  return (
    <section
      aria-labelledby={id}
      className="flex flex-col gap-3 rounded-md border p-4"
    >
      <h2 id={id} className="text-xl font-semibold">
        {title}
      </h2>
      {children}
    </section>
  )
}

export function CompetitorDashboard() {
  const query = useDashboard()

  if (query.isPending) return <p role="status">Chargement…</p>
  if (query.isError) {
    return (
      <div role="alert" className="flex flex-col gap-2">
        <p>{apiErrorMessage(query.error)}</p>
        <button
          className="w-fit underline"
          onClick={() => void query.refetch()}
        >
          Réessayer
        </button>
      </div>
    )
  }

  const data = query.data
  const category = data.category

  return (
    <div className="flex flex-col gap-6">
      <nav aria-label="Accès rapides" className="flex flex-wrap gap-4 text-sm">
        <Link to="/competitions" className="underline">
          Compétitions
        </Link>
        <Link to="/mes-inscriptions" className="underline">
          Mes inscriptions
        </Link>
        <Link to="/notifications" className="underline">
          Notifications
        </Link>
        <Link to="/mon-historique" className="underline">
          Mon historique
        </Link>
      </nav>

      <Block id="dash-competitions" title="Prochaines compétitions">
        {data.next_competitions.length === 0 ? (
          <p>Vous n’êtes inscrit à aucune compétition à venir.</p>
        ) : (
          <ul className="flex flex-col gap-2">
            {data.next_competitions.map((item) => (
              <li key={item.id}>
                <Link to={`/competitions/${item.id}`} className="underline">
                  {item.name}
                </Link>{' '}
                — prochaine série : {item.next_series.discipline.name},{' '}
                {when(item.next_series)}
                {item.series_count > 1 && ` (${item.series_count} séries)`}
              </li>
            ))}
          </ul>
        )}
      </Block>

      <Block id="dash-registrations" title="Mes inscriptions en cours">
        {data.registrations.length === 0 ? (
          <p>Aucune inscription en cours.</p>
        ) : (
          <>
            <ul className="flex flex-col gap-2">
              {data.registrations.map((item) => (
                <li key={item.id}>
                  {item.series.discipline.name} — {when(item.series)} (
                  <Link
                    to={`/competitions/${item.series.competition.id}`}
                    className="underline"
                  >
                    {item.series.competition.name}
                  </Link>
                  )
                </li>
              ))}
            </ul>
            <p className="text-sm">
              {data.registrations_count > data.registrations.length
                ? `${data.registrations.length} sur ${data.registrations_count} inscriptions affichées. `
                : ''}
              <Link to="/mes-inscriptions" className="underline">
                Voir toutes mes inscriptions
              </Link>
            </p>
          </>
        )}
      </Block>

      <Block id="dash-results" title="Mes derniers résultats">
        {data.recent_results.length === 0 ? (
          <p>Aucun résultat pour le moment.</p>
        ) : (
          <ul className="flex flex-col gap-2">
            {data.recent_results.map((item, index) => (
              <li key={index}>
                <strong>{item.score}</strong> — {item.series.discipline.name},{' '}
                {formatDate(item.series.date)} (
                <Link
                  to={`/competitions/${item.series.competition.id}`}
                  className="underline"
                >
                  {item.series.competition.name}
                </Link>
                )
              </li>
            ))}
          </ul>
        )}
      </Block>

      <Block id="dash-category" title="Ma catégorie">
        {category.status === 'computed' ? (
          <p>
            <strong>{category.name}</strong>
            {category.code && ` (${category.code})`}
            {category.season && ` — ${category.season.name}`}
          </p>
        ) : (
          <p>
            Catégorie non calculée.{' '}
            {categoryReasons[category.reason ?? ''] ?? ''}
          </p>
        )}
      </Block>

      <Block id="dash-reminders" title="Rappels à venir">
        {data.upcoming_reminders.length === 0 ? (
          <p>Aucun rappel prévu.</p>
        ) : (
          <ul className="flex flex-col gap-2">
            {data.upcoming_reminders.map((item, index) => (
              <li key={index}>
                {dateTime.format(new Date(item.due_at))} —{' '}
                {reminderLabels[item.type]} : {item.series.competition.name},{' '}
                {item.series.discipline.name}, {when(item.series)}
              </li>
            ))}
          </ul>
        )}
      </Block>
    </div>
  )
}
