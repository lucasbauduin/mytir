import { z } from 'zod'

export const notificationSchema = z.object({
  id: z.string(),
  type: z.string(),
  title: z.string(),
  message: z.string(),
  link: z.string().nullable(),
  read_at: z.string().nullable(),
  created_at: z.string().nullable(),
})

export const notificationPageSchema = z.object({
  data: z.array(notificationSchema),
  meta: z.object({
    current_page: z.number(),
    last_page: z.number(),
    total: z.number(),
  }),
})

export const notificationResponseSchema = z.object({ data: notificationSchema })
export const unreadCountSchema = z.object({
  data: z.object({ count: z.number() }),
})

export type AppNotification = z.infer<typeof notificationSchema>
