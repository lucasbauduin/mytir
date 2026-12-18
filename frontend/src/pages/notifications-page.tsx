import { NotificationList } from '@/features/notifications/notification-list'

export function NotificationsPage() {
  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Notifications</h1>
      <NotificationList />
    </main>
  )
}
