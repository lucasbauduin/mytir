import { keepPreviousData, useQuery } from '@tanstack/react-query'

import {
  myHistoryPageSchema,
  type MyHistoryFilters,
} from '@/features/my-history/schemas'
import { apiGet } from '@/services/api'

export function useMyHistory(filters: MyHistoryFilters, page: number) {
  const params = new URLSearchParams({ page: String(page) })
  if (filters.from) params.set('from', filters.from)
  if (filters.to) params.set('to', filters.to)
  return useQuery({
    queryKey: ['my-history', params.toString()],
    queryFn: () =>
      apiGet(`/me/history?${params.toString()}`, myHistoryPageSchema),
    placeholderData: keepPreviousData,
  })
}
