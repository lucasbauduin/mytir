import { z } from 'zod'

export const seriesSchema = z.object({
  id: z.string(),
  competition_id: z.string(),
  discipline: z.object({ id: z.string(), name: z.string() }),
  date: z.string(),
  start_time: z.string(),
  end_time: z.string(),
  capacity: z.number(),
  is_cancelled: z.boolean(),
  can_edit: z.boolean().optional(),
  can_edit_schedule: z.boolean().optional(),
  can_cancel: z.boolean().optional(),
  can_delete: z.boolean().optional(),
})
export type Series = z.infer<typeof seriesSchema>
export const seriesResponseSchema = z.object({ data: seriesSchema })
export const seriesListSchema = z.object({ data: z.array(seriesSchema) })

const isoDate = /^\d{4}-\d{2}-\d{2}$/
const time = /^([01]\d|2[0-3]):[0-5]\d$/

export const seriesFormSchema = z
  .object({
    discipline_id: z.string().min(1, 'Choisissez une discipline.'),
    date: z.string().regex(isoDate, 'Saisissez la date.'),
    start_time: z.string().regex(time, 'Saisissez l’heure de début.'),
    end_time: z.string().regex(time, 'Saisissez l’heure de fin.'),
    capacity: z
      .number({ error: 'Saisissez la capacité.' })
      .int('La capacité doit être un entier.')
      .min(1, 'La capacité doit être au moins 1.'),
  })
  .refine(
    (v) =>
      !time.test(v.start_time) ||
      !time.test(v.end_time) ||
      v.end_time > v.start_time,
    {
      path: ['end_time'],
      message: 'L’heure de fin doit être postérieure à l’heure de début.',
    },
  )
export type SeriesFormValues = z.infer<typeof seriesFormSchema>
