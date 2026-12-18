import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'

import {
  registrationPageSchema,
  registrationResponseSchema,
  type RegistrationFilters,
} from '@/features/registrations/schemas'
import { apiGet, apiGetBlob, apiPost, ensureCsrfCookie } from '@/services/api'

export type CorrectionBody = {
  exceptional_correction?: true
  justification?: string
}

export function useMyRegistrations(page: number, perPage = 25, enabled = true) {
  return useQuery({
    queryKey: ['registrations', 'mine', page, perPage],
    queryFn: () =>
      apiGet(
        `/me/registrations?page=${page}&per_page=${perPage}`,
        registrationPageSchema,
      ),
    placeholderData: keepPreviousData,
    enabled,
  })
}

export function useAllRegistrations(filters: RegistrationFilters) {
  const params = new URLSearchParams({ page: String(filters.page) })
  for (const key of [
    'competition_id',
    'discipline_id',
    'series_id',
    'last_name',
    'first_name',
  ] as const) {
    const value = filters[key].trim()
    if (value) params.set(key, value)
  }
  return useQuery({
    queryKey: ['registrations', 'all', params.toString()],
    queryFn: () =>
      apiGet(`/registrations?${params.toString()}`, registrationPageSchema),
    placeholderData: keepPreviousData,
  })
}

export type ExportFormat = 'csv' | 'xlsx'

const exportTypes: Record<ExportFormat, string> = {
  csv: 'text/csv',
  xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
}

/** Export des inscriptions selon les filtres courants ; le fichier n'est ni mis en cache ni conservé. */
export function useExportRegistrations(filters: RegistrationFilters) {
  return useMutation({
    mutationFn: ({
      format,
      includeCancelled,
    }: {
      format: ExportFormat
      includeCancelled: boolean
    }) => {
      const params = new URLSearchParams({ format })
      for (const key of [
        'competition_id',
        'discipline_id',
        'series_id',
        'last_name',
        'first_name',
      ] as const) {
        const value = filters[key].trim()
        if (value) params.set(key, value)
      }
      if (includeCancelled) params.set('include_cancelled', '1')
      return apiGetBlob(
        `/registrations/export?${params.toString()}`,
        exportTypes[format],
      )
    },
  })
}

export function useRegister(seriesId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async ({
      userId,
      ...correction
    }: { userId?: string } & CorrectionBody = {}) => {
      await ensureCsrfCookie()
      return apiPost(
        `/series/${encodeURIComponent(seriesId)}/registrations`,
        registrationResponseSchema,
        { ...(userId ? { user_id: userId } : {}), ...correction },
      )
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: ['registrations'] }),
  })
}

export function useMyRegistrationHistory(page: number) {
  return useQuery({
    queryKey: ['registrations', 'history', 'mine', page],
    queryFn: () =>
      apiGet(`/me/registrations/history?page=${page}`, registrationPageSchema),
    placeholderData: keepPreviousData,
  })
}

export function useSeriesRegistrationHistory(
  seriesId: string,
  enabled: boolean,
) {
  return useQuery({
    queryKey: ['registrations', 'history', 'series', seriesId],
    queryFn: () =>
      apiGet(
        `/series/${encodeURIComponent(seriesId)}/registrations/history`,
        registrationPageSchema,
      ),
    enabled,
  })
}

export function useCancelRegistration() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async ({
      registrationId,
      comment,
      ...correction
    }: {
      registrationId: string
      comment?: string
    } & CorrectionBody) => {
      await ensureCsrfCookie()
      return apiPost(
        `/registrations/${encodeURIComponent(registrationId)}/cancel`,
        registrationResponseSchema,
        { ...(comment ? { comment } : {}), ...correction },
      )
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: ['registrations'] }),
  })
}

export function useChangeRegistrationSeries() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async ({
      registrationId,
      seriesId,
      ...correction
    }: {
      registrationId: string
      seriesId: string
    } & CorrectionBody) => {
      await ensureCsrfCookie()
      return apiPost(
        `/registrations/${encodeURIComponent(registrationId)}/change`,
        registrationResponseSchema,
        { series_id: seriesId, ...correction },
      )
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: ['registrations'] }),
  })
}
