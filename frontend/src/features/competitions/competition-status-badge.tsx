import {
  competitionStatusLabels,
  type Competition,
} from '@/features/competitions/schemas'
import { cn } from '@/lib/utils'

const styles: Record<Competition['status'], string> = {
  DRAFT: 'bg-muted text-foreground',
  PUBLISHED: 'bg-blue-100 text-blue-900',
  REGISTRATIONS_OPEN: 'bg-green-100 text-green-900',
  REGISTRATIONS_CLOSED: 'bg-amber-100 text-amber-900',
  FINISHED: 'bg-slate-200 text-slate-900',
  CANCELLED: 'bg-red-100 text-red-900',
}

export function CompetitionStatusBadge({
  status,
}: {
  status: Competition['status']
}) {
  return (
    <span
      className={cn(
        'inline-block rounded-full px-2 py-0.5 text-xs font-medium',
        styles[status],
      )}
    >
      {competitionStatusLabels[status]}
    </span>
  )
}
