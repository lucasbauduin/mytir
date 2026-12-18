import { z } from 'zod'

import { userSchema } from '@/features/auth/schemas'

export const userPageSchema = z.object({
  data: z.array(userSchema),
  meta: z.object({
    current_page: z.number(),
    last_page: z.number(),
    total: z.number(),
  }),
})

export const userEditSchema = z
  .object({
    first_name: z.string().trim().min(1, 'Saisissez le prénom.').max(120),
    last_name: z.string().trim().min(1, 'Saisissez le nom.').max(120),
    phone: z.string().trim().max(40),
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
export type UserEditValues = z.infer<typeof userEditSchema>

export type UserFilters = {
  q: string
  role: '' | 'COMPETITOR' | 'SPORTS_MANAGEMENT'
  status: '' | 'INVITED' | 'ACTIVE' | 'DISABLED'
  page: number
}

export const roleLabels = {
  COMPETITOR: 'Compétiteur',
  SPORTS_MANAGEMENT: 'Gestion sportive',
} as const

export const statusLabels = {
  INVITED: 'Invité',
  ACTIVE: 'Actif',
  DISABLED: 'Désactivé',
} as const
