import { z } from 'zod'

export const myHistoryEventSchema = z.object({
  id: z.string(),
  type: z.string(),
  type_label: z.string(),
  occurred_at: z.string().nullable(),
  origin: z.enum(['COMPETITOR', 'SPORTS_MANAGEMENT', 'SYSTEM']),
  origin_label: z.string(),
  detail: z.string().nullable(),
  competition_name: z.string().nullable(),
  discipline_name: z.string().nullable(),
  series_date: z.string().nullable(),
  series_start_time: z.string().nullable(),
  series_end_time: z.string().nullable(),
  score: z.string().nullable(),
})

export const myHistoryPageSchema = z.object({
  data: z.array(myHistoryEventSchema),
  meta: z.object({
    current_page: z.number(),
    last_page: z.number(),
    total: z.number(),
  }),
})

export type MyHistoryEvent = z.infer<typeof myHistoryEventSchema>

export interface MyHistoryFilters {
  from: string
  to: string
}

export const emptyMyHistoryFilters: MyHistoryFilters = { from: '', to: '' }
