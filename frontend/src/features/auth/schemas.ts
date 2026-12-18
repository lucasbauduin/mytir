import { z } from 'zod'

export const categoryResultSchema = z.object({
  status: z.enum(['computed', 'not_computed']),
  reason: z
    .enum(['missing_data', 'no_season', 'no_matching_rule'])
    .nullable()
    .optional(),
  code: z.string().nullable().optional(),
  name: z.string().nullable().optional(),
  season: z.object({ id: z.string(), name: z.string() }).nullable().optional(),
})

export type CategoryResult = z.infer<typeof categoryResultSchema>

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
  category: categoryResultSchema.optional(),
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
