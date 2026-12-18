import { z } from 'zod'

export const newsStatuses = ['DRAFT', 'PUBLISHED', 'ARCHIVED'] as const

export const newsStatusLabels: Record<(typeof newsStatuses)[number], string> = {
  DRAFT: 'Brouillon',
  PUBLISHED: 'Publiée',
  ARCHIVED: 'Archivée',
}

export const newsSchema = z.object({
  id: z.string(),
  title: z.string(),
  content: z.string(),
  status: z.enum(newsStatuses),
  published_at: z.string().nullable(),
  created_at: z.string().optional(),
  updated_at: z.string().optional(),
  can_publish: z.boolean().optional(),
  can_unpublish: z.boolean().optional(),
  can_archive: z.boolean().optional(),
  can_republish: z.boolean().optional(),
  can_delete: z.boolean().optional(),
})

export const newsListSchema = z.object({ data: z.array(newsSchema) })
export const newsResponseSchema = z.object({ data: newsSchema })

export const newsFormSchema = z.object({
  title: z
    .string()
    .trim()
    .min(1, 'Le titre est obligatoire.')
    .max(200, '200 caractères maximum.'),
  content: z
    .string()
    .trim()
    .min(1, 'Le contenu est obligatoire.')
    .max(20000, '20 000 caractères maximum.'),
})

export type News = z.infer<typeof newsSchema>
export type NewsFormValues = z.infer<typeof newsFormSchema>
