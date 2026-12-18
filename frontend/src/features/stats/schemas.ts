import { z } from 'zod'

const statsSeasonSchema = z.object({
  id: z.string(),
  name: z.string(),
  start_date: z.string(),
  end_date: z.string(),
  is_active: z.boolean(),
})

export const statsResponseSchema = z.object({
  data: z.object({
    season: statsSeasonSchema.nullable(),
    competitors: z.object({ active: z.number(), disabled: z.number() }),
    competitions: z.object({ organized: z.number(), cancelled: z.number() }),
    participations: z.object({
      total: z.number(),
      distinct_competitors: z.number(),
    }),
    registrations: z.object({
      confirmed: z.number(),
      cancelled: z.number(),
      total: z.number(),
    }),
    fill_rate: z.object({
      average_percent: z.number().nullable(),
      series_count: z.number(),
    }),
    seasons_activity: z.array(
      z.object({
        season: statsSeasonSchema,
        competitions: z.number(),
        registrations: z.number(),
        participations: z.number(),
      }),
    ),
  }),
})
export type Stats = z.infer<typeof statsResponseSchema>['data']
