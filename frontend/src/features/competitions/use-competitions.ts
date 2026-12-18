import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'

import {
  competitionListSchema,
  competitionResponseSchema,
  type CompetitionFormValues,
} from '@/features/competitions/schemas'
import { apiGet, apiPatch, apiPost, ensureCsrfCookie } from '@/services/api'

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
      queryClient.invalidateQueries({ queryKey: competitionsKey }),
  })
}
