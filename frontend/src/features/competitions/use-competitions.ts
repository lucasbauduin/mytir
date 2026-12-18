import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'

import {
  competitionListSchema,
  competitionResponseSchema,
  type CompetitionFormValues,
  type competitionStatuses,
} from '@/features/competitions/schemas'
import {
  apiDeleteEmpty,
  apiGet,
  apiPatch,
  apiPost,
  ensureCsrfCookie,
} from '@/services/api'

const competitionsKey = ['competitions'] as const
const id = encodeURIComponent

export function useCompetitions(filters: { archived?: string } = {}) {
  const params = new URLSearchParams({ per_page: '100' })
  if (filters.archived) params.set('archived', filters.archived)
  return useQuery({
    queryKey: [...competitionsKey, 'list', filters],
    queryFn: () => apiGet(`/competitions?${params}`, competitionListSchema),
  })
}

export function useCompetition(competitionId: string) {
  return useQuery({
    queryKey: [...competitionsKey, 'detail', competitionId],
    queryFn: async () =>
      (
        await apiGet(
          `/competitions/${id(competitionId)}`,
          competitionResponseSchema,
        )
      ).data,
    retry: false,
  })
}

export function useSaveCompetition(competitionId?: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: Partial<CompetitionFormValues>) => {
      await ensureCsrfCookie()
      return competitionId
        ? apiPatch(
            `/competitions/${id(competitionId)}`,
            competitionResponseSchema,
            values,
          )
        : apiPost('/competitions', competitionResponseSchema, values)
    },
    onSuccess: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: competitionsKey }),
        queryClient.invalidateQueries({ queryKey: ['series'] }),
      ]),
  })
}

export type LifecycleAction =
  | { type: 'status'; status: (typeof competitionStatuses)[number] }
  | { type: 'archive' }
  | { type: 'unarchive' }
  | { type: 'delete' }

export function useCompetitionLifecycle(competitionId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (action: LifecycleAction) => {
      await ensureCsrfCookie()
      const base = `/competitions/${id(competitionId)}`
      if (action.type === 'delete') return apiDeleteEmpty(base)
      if (action.type === 'status') {
        return apiPost(`${base}/status`, competitionResponseSchema, {
          status: action.status,
        })
      }
      return apiPost(`${base}/${action.type}`, competitionResponseSchema)
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: competitionsKey }),
  })
}
