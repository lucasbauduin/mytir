import { z } from 'zod'

const email = z
  .string()
  .min(1, 'Saisissez votre adresse e-mail.')
  .email('Adresse e-mail invalide.')

const newPassword = z
  .string()
  .min(12, 'Le mot de passe doit contenir au moins 12 caractères.')
  .max(255, 'Le mot de passe est trop long.')

const passwordFields = {
  password: newPassword,
  password_confirmation: z.string().min(1, 'Confirmez le mot de passe.'),
}

const confirmationRule = {
  path: ['password_confirmation'],
  message: 'Les mots de passe ne correspondent pas.',
}

export const activateSchema = z
  .object(passwordFields)
  .refine((v) => v.password === v.password_confirmation, confirmationRule)
export type ActivateValues = z.infer<typeof activateSchema>

export const forgotPasswordSchema = z.object({ email })
export type ForgotPasswordValues = z.infer<typeof forgotPasswordSchema>

export const resetPasswordSchema = z
  .object({ email, ...passwordFields })
  .refine((v) => v.password === v.password_confirmation, confirmationRule)
export type ResetPasswordValues = z.infer<typeof resetPasswordSchema>

export const inviteSchema = z
  .object({
    first_name: z.string().trim().min(1, 'Saisissez le prénom.').max(120),
    last_name: z.string().trim().min(1, 'Saisissez le nom.').max(120),
    email,
    role: z.enum(['COMPETITOR', 'SPORTS_MANAGEMENT']),
    license_number: z.string().trim().max(60),
    birth_date: z.string(),
    sex: z.enum(['', 'M', 'F']),
  })
  .superRefine((values, ctx) => {
    if (values.role !== 'COMPETITOR') return
    const required = {
      license_number:
        'Le numéro de licence est obligatoire pour un compétiteur.',
      birth_date: 'La date de naissance est obligatoire pour un compétiteur.',
      sex: 'Le sexe est obligatoire pour un compétiteur.',
    } as const
    for (const [field, message] of Object.entries(required)) {
      if (!values[field as keyof typeof required]) {
        ctx.addIssue({ code: 'custom', path: [field], message })
      }
    }
  })
export type InviteValues = z.infer<typeof inviteSchema>

export const messageResponseSchema = z.object({ message: z.string() })
