import {
  useMutation,
  useQuery,
  useQueryClient,
  keepPreviousData,
} from '@tanstack/react-query'

import { messageResponseSchema } from '@/features/account/schemas'
import { currentUserKey } from '@/features/auth/use-auth'
import { userResponseSchema } from '@/features/auth/schemas'
import {
  loginHistorySchema,
  revokedSchema,
  sessionsSchema,
  type ChangePasswordValues,
  type EmailChangeValues,
  type ProfileValues,
  type ReauthValues,
} from '@/features/profile/schemas'
import {
  apiDelete,
  apiDeleteEmpty,
  apiGet,
  apiPatch,
  apiPost,
  apiPostEmpty,
  ensureCsrfCookie,
} from '@/services/api'

const sessionsKey = ['me', 'sessions'] as const

export function useUpdateProfile() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: ProfileValues) => {
      await ensureCsrfCookie()
      return (
        await apiPatch('/me', userResponseSchema, {
          ...values,
          phone: values.phone || null,
        })
      ).data
    },
    onSuccess: (user) => queryClient.setQueryData(currentUserKey, user),
  })
}

export function useChangePassword() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: ChangePasswordValues) => {
      await ensureCsrfCookie()
      return apiPost('/me/password', messageResponseSchema, values)
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: sessionsKey }),
  })
}

export function useRequestEmailChange() {
  return useMutation({
    mutationFn: async (values: EmailChangeValues) => {
      await ensureCsrfCookie()
      return apiPost('/me/email-change', messageResponseSchema, values)
    },
  })
}

export function useReauthenticate() {
  return useMutation({
    mutationFn: async (values: ReauthValues) => {
      await ensureCsrfCookie()
      await apiPostEmpty('/auth/reauthenticate', values)
    },
  })
}

export function useConfirmEmailChange() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (token: string) => {
      await ensureCsrfCookie()
      return apiPost('/auth/confirm-email-change', messageResponseSchema, {
        token,
      })
    },
    onSuccess: () =>
      queryClient.invalidateQueries({ queryKey: currentUserKey }),
  })
}

export function useSessions() {
  return useQuery({
    queryKey: sessionsKey,
    queryFn: () => apiGet('/me/sessions', sessionsSchema),
  })
}

export function useRevokeSession() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (id: string) => {
      await ensureCsrfCookie()
      await apiDeleteEmpty(`/me/sessions/${encodeURIComponent(id)}`)
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: sessionsKey }),
  })
}

export function useRevokeOtherSessions() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async () => {
      await ensureCsrfCookie()
      return apiDelete('/me/sessions', revokedSchema)
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: sessionsKey }),
  })
}

export function useLoginHistory(page: number) {
  return useQuery({
    queryKey: ['me', 'login-history', page],
    queryFn: () =>
      apiGet(`/me/login-history?page=${page}&per_page=25`, loginHistorySchema),
    placeholderData: keepPreviousData,
  })
}
