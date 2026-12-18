import { CompetitorDashboard } from '@/features/dashboard/competitor-dashboard'

export function DashboardPage() {
  return (
    <main className="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Mon tableau de bord</h1>
      <CompetitorDashboard />
    </main>
  )
}
