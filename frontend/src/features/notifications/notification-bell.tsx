import { Link } from 'react-router'

import { useUnreadCount } from '@/features/notifications/use-notifications'

export function NotificationBell() {
  const { data: count = 0 } = useUnreadCount()
  const label =
    count > 0
      ? `Notifications, ${count} non lue${count > 1 ? 's' : ''}`
      : 'Notifications, aucune non lue'

  return (
    <Link to="/notifications" aria-label={label} className="relative">
      <span aria-hidden="true">🔔</span>
      {count > 0 && (
        <span
          aria-hidden="true"
          className="bg-destructive absolute -top-2 -right-3 rounded-full px-1.5 text-xs text-white"
        >
          {count}
        </span>
      )}
    </Link>
  )
}
