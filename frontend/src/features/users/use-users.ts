import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'

import { userResponseSchema } from '@/features/auth/schemas'
import {
  userPageSchema,
  type UserEditValues,
  type UserFilters,
} from '@/features/users/schemas'
import { apiGet, apiPatch, apiPost, ensureCsrfCookie } from '@/services/api'

const usersKey = ['users'] as const

export function useUsers(filters: UserFilters) {
  const params = new URLSearchParams({ page: String(filters.page) })
  if (filters.q.trim()) params.set('q', filters.q.trim())
  if (filters.role) params.set('role', filters.role)
  if (filters.status) params.set('status', filters.status)

  return useQuery({
    queryKey: [...usersKey, 'list', params.toString()],
    queryFn: () => apiGet(`/users?${params.toString()}`, userPageSchema),
    placeholderData: keepPreviousData,
  })
}

export function useManagedUser(id: string) {
  return useQuery({
    queryKey: [...usersKey, 'detail', id],
    queryFn: async () =>
      (await apiGet(`/users/${encodeURIComponent(id)}`, userResponseSchema))
        .data,
  })
}

export function useUpdateManagedUser(id: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: UserEditValues) => {
      await ensureCsrfCookie()
      return (
        await apiPatch(`/users/${encodeURIComponent(id)}`, userResponseSchema, {
          ...values,
          phone: values.phone || null,
          license_number: values.license_number || null,
          birth_date: values.birth_date || null,
          sex: values.sex || null,
        })
      ).data
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: usersKey }),
  })
}

export function useChangeUserStatus(id: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (action: 'deactivate' | 'reactivate') => {
      await ensureCsrfCookie()
      return (
        await apiPost(
          `/users/${encodeURIComponent(id)}/${action}`,
          userResponseSchema,
        )
      ).data
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: usersKey }),
  })
}
