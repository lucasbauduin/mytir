import { useState } from 'react'
import { useNavigate } from 'react-router'

import { Button } from '@/components/ui/button'
import { CompetitionStatusBadge } from '@/features/competitions/competition-status-badge'
import { lifecycleErrorMessage } from '@/features/competitions/lifecycle-errors'
import {
  competitionStatusLabels,
  type Competition,
} from '@/features/competitions/schemas'
import {
  useCompetitionLifecycle,
  type LifecycleAction,
} from '@/features/competitions/use-competitions'

type Choice = { label: string; warning: string; action: LifecycleAction }

const statusActionLabels: Record<Competition['status'], string> = {
  DRAFT: 'Repasser en brouillon',
  PUBLISHED: 'Publier',
  REGISTRATIONS_OPEN: 'Ouvrir les inscriptions',
  REGISTRATIONS_CLOSED: 'Clôturer les inscriptions',
  FINISHED: 'Marquer comme terminée',
  CANCELLED: 'Annuler la compétition',
}

const statusWarnings: Partial<Record<Competition['status'], string>> = {
  PUBLISHED:
    'La compétition deviendra visible des compétiteurs. Aucune annonce n’est envoyée.',
  DRAFT: 'La compétition ne sera plus visible des compétiteurs.',
  FINISHED: 'Ce statut est définitif : résultats et présences seront figés.',
  CANCELLED:
    'Ce statut est définitif. L’historique et les résultats sont conservés.',
}

function choices(competition: Competition): Choice[] {
  const list: Choice[] = (competition.allowed_transitions ?? []).map(
    (status) => ({
      label: statusActionLabels[status],
      warning:
        statusWarnings[status] ??
        `Passer la compétition au statut « ${competitionStatusLabels[status]} » ?`,
      action: { type: 'status', status },
    }),
  )
  if (competition.can_archive) {
    list.push({
      label: 'Archiver',
      warning: 'La compétition sera masquée des listes ordinaires.',
      action: { type: 'archive' },
    })
  }
  if (competition.can_unarchive) {
    list.push({
      label: 'Désarchiver',
      warning: 'La compétition réapparaîtra dans les listes.',
      action: { type: 'unarchive' },
    })
  }
  if (competition.can_delete) {
    list.push({
      label: 'Supprimer le brouillon',
      warning: 'La suppression est définitive.',
      action: { type: 'delete' },
    })
  }
  return list
}

export function CompetitionLifecycleActions({
  competition,
}: {
  competition: Competition
}) {
  const lifecycle = useCompetitionLifecycle(competition.id)
  const navigate = useNavigate()
  const [pending, setPending] = useState<Choice | null>(null)

  const confirm = () => {
    if (!pending) return
    const deleting = pending.action.type === 'delete'
    lifecycle.mutate(pending.action, {
      onSuccess: () => deleting && void navigate('/competitions'),
      onSettled: () => setPending(null),
    })
  }

  return (
    <div className="flex flex-col gap-3">
      <p>
        Statut actuel : <CompetitionStatusBadge status={competition.status} />
      </p>
      {lifecycle.isError && (
        <p role="alert" className="text-destructive text-sm">
          {lifecycleErrorMessage(lifecycle.error)}
        </p>
      )}
      {pending ? (
        <div className="flex flex-col gap-2 text-sm">
          <p>
            {pending.warning} Confirmer : {pending.label.toLowerCase()} ?
          </p>
          <div className="flex flex-wrap gap-2">
            <Button disabled={lifecycle.isPending} onClick={confirm}>
              Confirmer
            </Button>
            <Button variant="outline" onClick={() => setPending(null)}>
              Annuler l’action
            </Button>
          </div>
        </div>
      ) : (
        <div className="flex flex-wrap gap-2">
          {choices(competition).map((choice) => (
            <Button
              key={choice.label}
              variant="outline"
              onClick={() => {
                lifecycle.reset()
                setPending(choice)
              }}
            >
              {choice.label}
            </Button>
          ))}
        </div>
      )}
    </div>
  )
}
