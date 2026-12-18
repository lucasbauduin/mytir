import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'

import {
  ApiError,
  apiGet,
  apiPost,
  apiPostEmpty,
  ensureCsrfCookie,
} from '@/services/api'
import {
  userResponseSchema,
  type LoginValues,
  type User,
} from '@/features/auth/schemas'

export const currentUserKey = ['me'] as const

/** Renvoie l'utilisateur connecté, ou null si la session est absente/expirée (401). */
export function useCurrentUser() {
  return useQuery({
    queryKey: currentUserKey,
    queryFn: async (): Promise<User | null> => {
      try {
        return (await apiGet('/me', userResponseSchema)).data
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) return null
        throw error
      }
    },
    retry: false,
    staleTime: 60_000,
  })
}

export function useLogin() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (values: LoginValues) => {
      await ensureCsrfCookie()
      return (await apiPost('/auth/login', userResponseSchema, values)).data
    },
    onSuccess: (user) => queryClient.setQueryData(currentUserKey, user),
  })
}

export function useLogout() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: () => apiPostEmpty('/auth/logout'),
    onSettled: () => {
      queryClient.clear()
      queryClient.setQueryData(currentUserKey, null)
    },
  })
}
