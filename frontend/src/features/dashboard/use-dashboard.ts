import { useQuery } from '@tanstack/react-query'

import { dashboardResponseSchema } from '@/features/dashboard/schemas'
import { apiGet } from '@/services/api'

export function useDashboard() {
  return useQuery({
    queryKey: ['me-dashboard'],
    queryFn: async () =>
      (await apiGet('/me/dashboard', dashboardResponseSchema)).data,
  })
}
