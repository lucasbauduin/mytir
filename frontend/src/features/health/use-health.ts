import { useQuery } from '@tanstack/react-query'
import { z } from 'zod'

import { apiGet } from '@/services/api'

const healthSchema = z.object({
  status: z.enum(['ok', 'degraded']),
  database: z.enum(['up', 'down']),
})

export type Health = z.infer<typeof healthSchema>

export function useHealth() {
  return useQuery({
    queryKey: ['health'],
    queryFn: () => apiGet('/health', healthSchema),
    retry: false,
  })
}
