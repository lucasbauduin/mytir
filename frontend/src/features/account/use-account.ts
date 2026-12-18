import { useMutation } from '@tanstack/react-query'

import {
  messageResponseSchema,
  type ForgotPasswordValues,
  type InviteValues,
  type ResetPasswordValues,
} from '@/features/account/schemas'
import { userResponseSchema } from '@/features/auth/schemas'
import { apiPost, ensureCsrfCookie } from '@/services/api'

async function post<T>(
  path: string,
  schema: Parameters<typeof apiPost<T>>[1],
  body: unknown,
) {
  await ensureCsrfCookie()
  return apiPost(path, schema, body)
}

export function useActivate(token: string) {
  return useMutation({
    mutationFn: (values: { password: string; password_confirmation: string }) =>
      post('/auth/activate', userResponseSchema, { token, ...values }),
  })
}

export function useForgotPassword() {
  return useMutation({
    mutationFn: (values: ForgotPasswordValues) =>
      post('/auth/forgot-password', messageResponseSchema, values),
  })
}

export function useResetPassword(token: string) {
  return useMutation({
    mutationFn: (values: ResetPasswordValues) =>
      post('/auth/reset-password', messageResponseSchema, { token, ...values }),
  })
}

export function useInviteUser() {
  return useMutation({
    mutationFn: (values: InviteValues) =>
      post('/invitations', userResponseSchema, {
        ...values,
        license_number: values.license_number || null,
        birth_date: values.birth_date || null,
        sex: values.sex || null,
      }),
  })
}
