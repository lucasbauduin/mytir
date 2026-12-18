import { useState } from 'react'
import { useNavigate } from 'react-router'

import { Button } from '@/components/ui/button'
import { newsErrorMessage } from '@/features/news/news-errors'
import type { News } from '@/features/news/schemas'
import { useNewsLifecycle, type NewsAction } from '@/features/news/use-news'

type Choice = { label: string; warning: string; action: NewsAction }

function choices(news: News): Choice[] {
  const list: Choice[] = []
  if (news.can_publish) {
    list.push({
      label: 'Publier',
      warning:
        'L’actualité deviendra visible des compétiteurs. Si c’est sa première publication, tous les comptes actifs recevront une notification et un e-mail.',
      action: 'publish',
    })
  }
  if (news.can_unpublish) {
    list.push({
      label: 'Dépublier',
      warning:
        'L’actualité repasse en brouillon et n’est plus visible des compétiteurs. Aucune annonce n’est envoyée.',
      action: 'unpublish',
    })
  }
  if (news.can_archive) {
    list.push({
      label: 'Archiver',
      warning: 'L’actualité ne sera plus visible des compétiteurs.',
      action: 'archive',
    })
  }
  if (news.can_republish) {
    list.push({
      label: 'Republier',
      warning:
        'L’actualité redevient visible. Aucune nouvelle annonce n’est envoyée.',
      action: 'republish',
    })
  }
  if (news.can_delete) {
    list.push({
      label: 'Supprimer le brouillon',
      warning: 'La suppression est définitive.',
      action: 'delete',
    })
  }
  return list
}

export function NewsActions({ news }: { news: News }) {
  const lifecycle = useNewsLifecycle(news.id)
  const navigate = useNavigate()
  const [pending, setPending] = useState<Choice | null>(null)

  const confirm = () => {
    if (!pending) return
    const deleting = pending.action === 'delete'
    lifecycle.mutate(pending.action, {
      onSuccess: () => deleting && void navigate('/actualites'),
      onSettled: () => setPending(null),
    })
  }

  return (
    <div className="flex flex-col gap-3">
      {lifecycle.isError && (
        <p role="alert" className="text-destructive text-sm">
          {newsErrorMessage(lifecycle.error)}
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
          {choices(news).map((choice) => (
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
