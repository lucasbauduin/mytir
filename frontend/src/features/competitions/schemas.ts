import { z } from 'zod'

import {
  disciplineSchema,
  shootingRangeSchema,
} from '@/features/referentials/schemas'

export const competitionStatuses = [
  'DRAFT',
  'PUBLISHED',
  'REGISTRATIONS_OPEN',
  'REGISTRATIONS_CLOSED',
  'FINISHED',
  'CANCELLED',
] as const

export const competitionStatusLabels: Record<
  (typeof competitionStatuses)[number],
  string
> = {
  DRAFT: 'Brouillon',
  PUBLISHED: 'Publiée',
  REGISTRATIONS_OPEN: 'Inscriptions ouvertes',
  REGISTRATIONS_CLOSED: 'Inscriptions closes',
  FINISHED: 'Terminée',
  CANCELLED: 'Annulée',
}

export const competitionSchema = z.object({
  id: z.string(),
  name: z.string(),
  description: z.string().nullable(),
  start_date: z.string(),
  end_date: z.string(),
  status: z.enum(competitionStatuses),
  season: z.object({
    id: z.string(),
    name: z.string(),
    is_active: z.boolean(),
  }),
  shooting_range: shootingRangeSchema,
  disciplines: z.array(disciplineSchema),
  archived_at: z.string().nullable().optional(),
  can_edit: z.boolean().optional(),
  can_edit_planning: z.boolean().optional(),
  allowed_transitions: z.array(z.enum(competitionStatuses)).optional(),
  can_archive: z.boolean().optional(),
  can_unarchive: z.boolean().optional(),
  can_delete: z.boolean().optional(),
})
export type Competition = z.infer<typeof competitionSchema>
export const competitionResponseSchema = z.object({ data: competitionSchema })
export const competitionListSchema = z.object({
  data: z.array(competitionSchema),
})

const isoDate = /^\d{4}-\d{2}-\d{2}$/

export const competitionFormSchema = z
  .object({
    name: z.string().trim().min(1, 'Saisissez le nom.').max(180),
    shooting_range_id: z.string().min(1, 'Choisissez un stand.'),
    start_date: z.string().regex(isoDate, 'Saisissez la date de début.'),
    end_date: z.string().regex(isoDate, 'Saisissez la date de fin.'),
    description: z.string().trim().max(5000),
    discipline_ids: z.array(z.string()),
  })
  .refine((v) => !isoDate.test(v.start_date) || v.end_date >= v.start_date, {
    path: ['end_date'],
    message:
      'La date de fin doit être postérieure ou égale à la date de début.',
  })
export type CompetitionFormValues = z.infer<typeof competitionFormSchema>
