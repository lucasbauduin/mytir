import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'

import {
  notificationPageSchema,
  notificationResponseSchema,
  unreadCountSchema,
} from '@/features/notifications/schemas'
import { apiGet, apiPost, ensureCsrfCookie } from '@/services/api'

const key = ['notifications'] as const

export function useUnreadCount() {
  return useQuery({
    queryKey: [...key, 'unread-count'],
    queryFn: async () =>
      (await apiGet('/notifications/unread-count', unreadCountSchema)).data
        .count,
    refetchInterval: 60_000,
  })
}

export function useNotifications(page: number) {
  return useQuery({
    queryKey: [...key, 'list', page],
    queryFn: () =>
      apiGet(`/notifications?page=${page}`, notificationPageSchema),
    placeholderData: keepPreviousData,
  })
}

export function useMarkNotificationRead() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (id: string) => {
      await ensureCsrfCookie()
      return apiPost(
        `/notifications/${encodeURIComponent(id)}/read`,
        notificationResponseSchema,
      )
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: key }),
  })
}
