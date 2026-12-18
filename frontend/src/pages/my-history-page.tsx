import { MyHistoryList } from '@/features/my-history/my-history-list'

export function MyHistoryPage() {
  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-6 px-4 py-8">
      <h1 className="text-3xl font-bold">Mon historique</h1>
      <MyHistoryList />
    </main>
  )
}
