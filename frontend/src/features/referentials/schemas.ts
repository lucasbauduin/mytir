import { z } from 'zod'

export const disciplineSchema = z.object({
  id: z.string(),
  name: z.string(),
  description: z.string().nullable(),
  is_active: z.boolean(),
})
export type Discipline = z.infer<typeof disciplineSchema>
export const disciplineResponseSchema = z.object({ data: disciplineSchema })
export const disciplineListSchema = z.object({
  data: z.array(disciplineSchema),
})

export const shootingRangeSchema = z.object({
  id: z.string(),
  name: z.string(),
  address: z.string(),
  postal_code: z.string(),
  city: z.string(),
  additional_info: z.string().nullable(),
  is_active: z.boolean(),
})
export type ShootingRange = z.infer<typeof shootingRangeSchema>
export const shootingRangeResponseSchema = z.object({
  data: shootingRangeSchema,
})
export const shootingRangeListSchema = z.object({
  data: z.array(shootingRangeSchema),
})

export const disciplineFormSchema = z.object({
  name: z.string().trim().min(1, 'Saisissez le nom.').max(120),
  description: z.string().trim().max(5000),
})
export type DisciplineFormValues = z.infer<typeof disciplineFormSchema>

export const shootingRangeFormSchema = z.object({
  name: z.string().trim().min(1, 'Saisissez le nom.').max(150),
  address: z.string().trim().min(1, 'Saisissez l’adresse.').max(255),
  postal_code: z.string().trim().min(1, 'Saisissez le code postal.').max(20),
  city: z.string().trim().min(1, 'Saisissez la ville.').max(120),
  additional_info: z.string().trim().max(5000),
})
export type ShootingRangeFormValues = z.infer<typeof shootingRangeFormSchema>
