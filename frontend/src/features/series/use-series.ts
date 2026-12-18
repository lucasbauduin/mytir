import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'

import {
  seriesListSchema,
  seriesResponseSchema,
  type SeriesFormValues,
} from '@/features/series/schemas'
import {
  apiDeleteEmpty,
  apiGet,
  apiPatch,
  apiPost,
  ensureCsrfCookie,
} from '@/services/api'

const id = encodeURIComponent

export function useSeries(competitionId: string) {
  return useQuery({
    queryKey: ['series', competitionId],
    queryFn: async () =>
      (
        await apiGet(
          `/competitions/${id(competitionId)}/series`,
          seriesListSchema,
        )
      ).data,
  })
}

export function useCreateSeries(competitionId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: SeriesFormValues) => {
      await ensureCsrfCookie()
      return apiPost(
        `/competitions/${id(competitionId)}/series`,
        seriesResponseSchema,
        values,
      )
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: ['series', competitionId] }),
  })
}

export function useUpdateSeries(competitionId: string, seriesId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: Partial<SeriesFormValues>) => {
      await ensureCsrfCookie()
      return apiPatch(`/series/${id(seriesId)}`, seriesResponseSchema, values)
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: ['series', competitionId] }),
  })
}

export function useSeriesAction(competitionId: string, seriesId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (action: 'cancel' | 'delete') => {
      await ensureCsrfCookie()
      if (action === 'delete') {
        await apiDeleteEmpty(`/series/${id(seriesId)}`)
        return
      }
      await apiPost(`/series/${id(seriesId)}/cancel`, seriesResponseSchema, {})
    },
    onSettled: () =>
      queryClient.invalidateQueries({ queryKey: ['series', competitionId] }),
  })
}
