import { newsStatusLabels, type News } from '@/features/news/schemas'
import { cn } from '@/lib/utils'

const styles: Record<News['status'], string> = {
  DRAFT: 'bg-muted text-foreground',
  PUBLISHED: 'bg-green-100 text-green-900',
  ARCHIVED: 'bg-slate-200 text-slate-900',
}

export function NewsStatusBadge({ status }: { status: News['status'] }) {
  return (
    <span
      className={cn(
        'inline-block rounded-full px-2 py-0.5 text-xs font-medium',
        styles[status],
      )}
    >
      {newsStatusLabels[status]}
    </span>
  )
}
