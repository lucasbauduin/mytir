import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'

import {
  clubSettingsResponseSchema,
  type ClubSettingsFormValues,
} from '@/features/club/schemas'
import { apiGet, apiPatch, ensureCsrfCookie } from '@/services/api'

export function useClubSettings() {
  return useQuery({
    queryKey: ['club-settings'],
    queryFn: () => apiGet('/club-settings', clubSettingsResponseSchema),
  })
}

export function useSaveClubSettings() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: ClubSettingsFormValues) => {
      await ensureCsrfCookie()
      return apiPatch('/club-settings', clubSettingsResponseSchema, {
        ...values,
        address: values.address || null,
        postal_code: values.postal_code || null,
        city: values.city || null,
        contact_email: values.contact_email || null,
        phone: values.phone || null,
      })
    },
    onSuccess: (response) =>
      queryClient.setQueryData(['club-settings'], response),
  })
}
