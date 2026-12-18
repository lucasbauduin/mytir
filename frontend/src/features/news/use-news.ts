import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'

import {
  newsListSchema,
  newsResponseSchema,
  type NewsFormValues,
} from '@/features/news/schemas'
import {
  apiDeleteEmpty,
  apiGet,
  apiPatch,
  apiPost,
  ensureCsrfCookie,
} from '@/services/api'

const newsKey = ['news'] as const
const id = encodeURIComponent

export function useNewsList(status?: string) {
  const params = new URLSearchParams({ per_page: '100' })
  if (status) params.set('status', status)
  return useQuery({
    queryKey: [...newsKey, 'list', status ?? ''],
    queryFn: () => apiGet(`/news?${params}`, newsListSchema),
  })
}

export function useNews(newsId: string) {
  return useQuery({
    queryKey: [...newsKey, 'detail', newsId],
    queryFn: async () =>
      (await apiGet(`/news/${id(newsId)}`, newsResponseSchema)).data,
    retry: false,
  })
}

export function useSaveNews(newsId?: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: Partial<NewsFormValues>) => {
      await ensureCsrfCookie()
      return newsId
        ? apiPatch(`/news/${id(newsId)}`, newsResponseSchema, values)
        : apiPost('/news', newsResponseSchema, values)
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: newsKey }),
  })
}

export type NewsAction =
  'publish' | 'unpublish' | 'archive' | 'republish' | 'delete'

export function useNewsLifecycle(newsId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (action: NewsAction) => {
      await ensureCsrfCookie()
      const base = `/news/${id(newsId)}`
      if (action === 'delete') return apiDeleteEmpty(base)
      return apiPost(`${base}/${action}`, newsResponseSchema)
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: newsKey }),
  })
}
