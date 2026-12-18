import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'

import {
  disciplineListSchema,
  disciplineResponseSchema,
  shootingRangeListSchema,
  shootingRangeResponseSchema,
  type DisciplineFormValues,
  type ShootingRangeFormValues,
} from '@/features/referentials/schemas'
import { apiGet, apiPatch, apiPost, ensureCsrfCookie } from '@/services/api'

const id = encodeURIComponent

export function useDisciplines() {
  return useQuery({
    queryKey: ['disciplines'],
    queryFn: () => apiGet('/disciplines', disciplineListSchema),
  })
}

export function useSaveDiscipline(disciplineId?: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: DisciplineFormValues) => {
      await ensureCsrfCookie()
      return disciplineId
        ? apiPatch(
            `/disciplines/${id(disciplineId)}`,
            disciplineResponseSchema,
            values,
          )
        : apiPost('/disciplines', disciplineResponseSchema, values)
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: ['disciplines'] }),
  })
}

export function useSetDisciplineActive() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (v: { id: string; active: boolean }) => {
      await ensureCsrfCookie()
      return apiPost(
        `/disciplines/${id(v.id)}/${v.active ? 'activate' : 'deactivate'}`,
        disciplineResponseSchema,
        {},
      )
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: ['disciplines'] }),
  })
}

export function useShootingRanges() {
  return useQuery({
    queryKey: ['shooting-ranges'],
    queryFn: () => apiGet('/shooting-ranges', shootingRangeListSchema),
  })
}

export function useSaveShootingRange(rangeId?: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: ShootingRangeFormValues) => {
      await ensureCsrfCookie()
      const body = {
        ...values,
        additional_info: values.additional_info || null,
      }
      return rangeId
        ? apiPatch(
            `/shooting-ranges/${id(rangeId)}`,
            shootingRangeResponseSchema,
            body,
          )
        : apiPost('/shooting-ranges', shootingRangeResponseSchema, body)
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: ['shooting-ranges'] }),
  })
}

export function useSetShootingRangeActive() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (v: { id: string; active: boolean }) => {
      await ensureCsrfCookie()
      return apiPost(
        `/shooting-ranges/${id(v.id)}/${v.active ? 'activate' : 'deactivate'}`,
        shootingRangeResponseSchema,
        {},
      )
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: ['shooting-ranges'] }),
  })
}
