import { z } from 'zod'

export const clubSettingsSchema = z.object({
  club_name: z.string(),
  address: z.string().nullable(),
  postal_code: z.string().nullable(),
  city: z.string().nullable(),
  contact_email: z.string().nullable(),
  phone: z.string().nullable(),
  updated_at: z.string(),
})
export type ClubSettings = z.infer<typeof clubSettingsSchema>
export const clubSettingsResponseSchema = z.object({ data: clubSettingsSchema })

export const clubSettingsFormSchema = z.object({
  club_name: z.string().trim().min(1, 'Saisissez le nom du club.').max(150),
  address: z.string().trim().max(255),
  postal_code: z.string().trim().max(20),
  city: z.string().trim().max(120),
  contact_email: z
    .string()
    .trim()
    .max(255)
    .refine(
      (value) => value === '' || z.email().safeParse(value).success,
      'Saisissez une adresse e-mail valide.',
    ),
  phone: z.string().trim().max(30),
})
export type ClubSettingsFormValues = z.infer<typeof clubSettingsFormSchema>
