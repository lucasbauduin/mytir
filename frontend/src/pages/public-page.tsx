import type { ReactNode } from 'react'

import { Card, CardContent, CardTitle } from '@/components/ui/card'

export function PublicPage({
  title,
  children,
}: {
  title: string
  children: ReactNode
}) {
  return (
    <main className="mx-auto flex min-h-screen max-w-md flex-col justify-center gap-6 px-4 py-12">
      <header>
        <h1 className="text-3xl font-bold">MyTir</h1>
      </header>
      <Card>
        <CardTitle>{title}</CardTitle>
        <CardContent>{children}</CardContent>
      </Card>
    </main>
  )
}
