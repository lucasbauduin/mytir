import { HealthStatus } from '@/features/health/health-status'

export function HomePage() {
  return (
    <main className="mx-auto flex min-h-screen max-w-2xl flex-col gap-6 px-4 py-12">
      <header>
        <h1 className="text-3xl font-bold">MyTir</h1>
        <p className="text-muted-foreground mt-2">
          Gestion sportive du club de tir.
        </p>
      </header>
      <HealthStatus />
    </main>
  )
}
