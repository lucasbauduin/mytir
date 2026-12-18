import { keepPreviousData, useQuery } from '@tanstack/react-query'

import { statsResponseSchema } from '@/features/stats/schemas'
import { apiGet } from '@/services/api'

export function useStats(seasonId: string) {
  return useQuery({
    queryKey: ['stats', seasonId],
    queryFn: async () =>
      (
        await apiGet(
          seasonId ? `/stats?season=${encodeURIComponent(seasonId)}` : '/stats',
          statsResponseSchema,
        )
      ).data,
    placeholderData: keepPreviousData,
  })
}
