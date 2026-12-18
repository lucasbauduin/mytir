import { z } from 'zod'

const reasons = [
  'USER_REQUEST',
  'MANAGEMENT_REQUEST',
  'SERIES_CANCELLED',
  'COMPETITION_CANCELLED',
] as const

export const reasonLabels = {
  USER_REQUEST: 'Demande du compétiteur',
  MANAGEMENT_REQUEST: 'Demande de la gestion sportive',
  SERIES_CANCELLED: 'Série annulée',
  COMPETITION_CANCELLED: 'Compétition annulée',
} as const

export const originLabels = {
  COMPETITOR: 'Compétiteur',
  SPORTS_MANAGEMENT: 'Gestion sportive',
  SYSTEM: 'Système',
} as const

export const registrationSchema = z.object({
  id: z.string(),
  status: z.enum(['CONFIRMED', 'CANCELLED']),
  attendance_status: z.enum(['NOT_RECORDED', 'PRESENT', 'ABSENT']),
  result: z
    .object({ score: z.string(), updated_at: z.string() })
    .nullable()
    .optional(),
  previous_registration_id: z.string().nullable().optional(),
  created_at: z.string(),
  cancelled_at: z.string().nullable().optional(),
  cancellation_reason: z.enum(reasons).nullable().optional(),
  cancellation_comment: z.string().nullable().optional(),
  cancelled_by: z
    .object({ id: z.string(), first_name: z.string(), last_name: z.string() })
    .nullable()
    .optional(),
  events: z
    .array(
      z.object({
        type: z.enum(['REGISTERED', 'SERIES_CHANGED', 'CANCELLED']),
        at: z.string(),
        origin: z.enum(['COMPETITOR', 'SPORTS_MANAGEMENT', 'SYSTEM']),
        reason: z.enum(reasons).optional(),
        replaced_by_series_change: z.boolean().optional(),
      }),
    )
    .optional(),
  series: z.object({
    id: z.string(),
    date: z.string(),
    start_time: z.string(),
    end_time: z.string(),
    is_cancelled: z.boolean(),
    discipline: z.object({ id: z.string(), name: z.string() }),
    competition: z.object({
      id: z.string(),
      name: z.string(),
      status: z.string().optional(),
    }),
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
