import { z } from 'zod'

const newPassword = z
  .string()
  .min(12, 'Le mot de passe doit contenir au moins 12 caractères.')
  .max(255, 'Le mot de passe est trop long.')

export const profileSchema = z.object({
  first_name: z.string().trim().min(1, 'Saisissez le prénom.').max(120),
  last_name: z.string().trim().min(1, 'Saisissez le nom.').max(120),
  phone: z.string().trim().max(40, 'Numéro trop long.'),
})
export type ProfileValues = z.infer<typeof profileSchema>

export const emailChangeSchema = z.object({
  email: z
    .string()
    .min(1, 'Saisissez la nouvelle adresse e-mail.')
    .email('Adresse e-mail invalide.'),
})
export type EmailChangeValues = z.infer<typeof emailChangeSchema>

export const changePasswordSchema = z
  .object({
    current_password: z.string().min(1, 'Saisissez votre mot de passe actuel.'),
    password: newPassword,
    password_confirmation: z.string().min(1, 'Confirmez le mot de passe.'),
  })
  .refine((v) => v.password === v.password_confirmation, {
    path: ['password_confirmation'],
    message: 'Les mots de passe ne correspondent pas.',
  })
export type ChangePasswordValues = z.infer<typeof changePasswordSchema>

export const reauthSchema = z.object({
  password: z.string().min(1, 'Saisissez votre mot de passe.'),
})
export type ReauthValues = z.infer<typeof reauthSchema>

export const sessionsSchema = z.object({
  data: z.array(
    z.object({
      id: z.string(),
      current: z.boolean(),
      ip_address: z.string().nullable(),
      device_label: z.string(),
      last_activity_at: z.string(),
    }),
  ),
})

export const loginHistorySchema = z.object({
  data: z.array(
    z.object({
      id: z.number(),
      event_type: z.enum(['SUCCESS', 'FAILURE']),
      ip_address: z.string().nullable(),
      device_label: z.string(),
      created_at: z.string().nullable(),
    }),
  ),
  meta: z.object({
    current_page: z.number(),
    last_page: z.number(),
  }),
})

export const revokedSchema = z.object({ revoked: z.number() })
