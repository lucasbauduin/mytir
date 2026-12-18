import { z } from 'zod'

export const registrationSchema = z.object({
  id: z.string(),
  status: z.enum(['CONFIRMED', 'CANCELLED']),
  attendance_status: z.enum(['NOT_RECORDED', 'PRESENT', 'ABSENT']),
  created_at: z.string(),
  series: z.object({
    id: z.string(),
    date: z.string(),
    start_time: z.string(),
    end_time: z.string(),
    is_cancelled: z.boolean(),
    discipline: z.object({ id: z.string(), name: z.string() }),
    competition: z.object({ id: z.string(), name: z.string() }),
  }),
  competitor: z
    .object({ id: z.string(), first_name: z.string(), last_name: z.string() })
    .optional(),
})
export type Registration = z.infer<typeof registrationSchema>

export const registrationResponseSchema = z.object({ data: registrationSchema })
export const registrationPageSchema = z.object({
  data: z.array(registrationSchema),
  meta: z.object({
    current_page: z.number(),
    last_page: z.number(),
    total: z.number(),
  }),
})

export type RegistrationFilters = {
  competition_id: string
  discipline_id: string
  series_id: string
  last_name: string
  first_name: string
  page: number
}

export const statusLabels = {
  CONFIRMED: 'Confirmée',
  CANCELLED: 'Annulée',
} as const
