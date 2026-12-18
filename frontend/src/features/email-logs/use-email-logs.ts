import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'

import {
  emailLogPageSchema,
  emailLogResponseSchema,
} from '@/features/email-logs/schemas'
import { apiGet, apiPost, ensureCsrfCookie } from '@/services/api'

const key = ['email-logs'] as const

export function useEmailLogs(status: string, page: number) {
  const params = new URLSearchParams({ page: String(page) })
  if (status) params.set('status', status)
  return useQuery({
    queryKey: [...key, params.toString()],
    queryFn: () =>
      apiGet(`/email-logs?${params.toString()}`, emailLogPageSchema),
    placeholderData: keepPreviousData,
  })
}

export function useRetryEmail() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (id: string) => {
      await ensureCsrfCookie()
      return apiPost(
        `/email-logs/${encodeURIComponent(id)}/retry`,
        emailLogResponseSchema,
      )
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: key }),
  })
}
