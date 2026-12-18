import { z } from 'zod'

export const userSchema = z.object({
  id: z.string(),
  first_name: z.string(),
  last_name: z.string(),
  email: z.string(),
  phone: z.string().nullable(),
  license_number: z.string().nullable(),
  birth_date: z.string().nullable(),
  sex: z.enum(['M', 'F']).nullable(),
  role: z.enum(['SPORTS_MANAGEMENT', 'COMPETITOR']),
  status: z.enum(['INVITED', 'ACTIVE', 'DISABLED']),
  pending_email: z.string().nullable().optional(),
})

export const userResponseSchema = z.object({ data: userSchema })

export type User = z.infer<typeof userSchema>

export const loginSchema = z.object({
  email: z
    .string()
    .min(1, 'Saisissez votre adresse e-mail.')
    .email('Adresse e-mail invalide.'),
  password: z.string().min(1, 'Saisissez votre mot de passe.'),
})

export type LoginValues = z.infer<typeof loginSchema>
