import { z } from 'zod'

const seriesSchema = z.object({
  date: z.string(),
  start_time: z.string(),
  end_time: z.string(),
  is_cancelled: z.boolean(),
  discipline: z.object({ name: z.string() }),
  competition: z.object({
    id: z.string(),
    name: z.string(),
    status: z.string(),
  }),
})

export const reminderLabels = {
  SEVEN_DAYS: '7 jours avant',
  FORTY_EIGHT_HOURS: '48 heures avant',
  EVENING_BEFORE: 'La veille au soir',
} as const

export const dashboardResponseSchema = z.object({
  data: z.object({
    next_competitions: z.array(
      z.object({
        id: z.string(),
        name: z.string(),
        status: z.string(),
        series_count: z.number(),
        next_series: seriesSchema,
      }),
    ),
    registrations: z.array(z.object({ id: z.string(), series: seriesSchema })),
    registrations_count: z.number(),
    recent_results: z.array(
      z.object({
        score: z.string(),
        updated_at: z.string(),
        series: seriesSchema,
      }),
    ),
    category: z.object({
      status: z.enum(['computed', 'not_computed']),
      reason: z.string().nullable(),
      code: z.string().nullable(),
      name: z.string().nullable(),
      season: z.object({ id: z.string(), name: z.string() }).nullable(),
    }),
    upcoming_reminders: z.array(
      z.object({
        type: z.enum(['SEVEN_DAYS', 'FORTY_EIGHT_HOURS', 'EVENING_BEFORE']),
        due_at: z.string(),
        series: seriesSchema,
      }),
    ),
  }),
})
export type Dashboard = z.infer<typeof dashboardResponseSchema>['data']
