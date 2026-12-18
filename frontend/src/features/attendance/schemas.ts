import { z } from 'zod'

export const attendanceStatuses = ['NOT_RECORDED', 'PRESENT', 'ABSENT'] as const
export const attendanceStatusSchema = z.enum(attendanceStatuses)
export type AttendanceStatus = z.infer<typeof attendanceStatusSchema>

export const attendanceLabels: Record<AttendanceStatus, string> = {
  NOT_RECORDED: 'Non renseignée',
  PRESENT: 'Présent',
  ABSENT: 'Absent',
}

export const resultSummarySchema = z.object({
  score: z.string(),
  updated_at: z.string(),
})

export const scoreInputSchema = z
  .string()
  .trim()
  .regex(
    /^\d{1,6}([.,]\d{1,2})?$/,
    'Score invalide : nombre positif, deux décimales au plus.',
  )
  .transform((value) => value.replace(',', '.'))

export const resultUpdateSchema = z.object({
  data: z.object({
    registration_id: z.string(),
    score: z.string(),
    updated_at: z.string(),
  }),
})

export const participantsSchema = z.object({
  data: z.array(
    z.object({
      registration_id: z.string(),
      attendance_status: attendanceStatusSchema,
      result: resultSummarySchema.nullable().optional(),
      competitor: z.object({
        id: z.string(),
        first_name: z.string(),
        last_name: z.string(),
        license_number: z.string().nullable(),
      }),
    }),
  ),
  meta: z.object({
    attendance_open: z.boolean(),
    result_open: z.boolean().optional(),
  }),
})

export const attendanceUpdateSchema = z.object({
  data: z.object({
    registration_id: z.string(),
    attendance_status: attendanceStatusSchema,
  }),
})

export const attendanceSheetSchema = z.object({
  data: z.object({
    competition: z.object({ id: z.string(), name: z.string() }),
    discipline: z.object({ id: z.string(), name: z.string() }),
    series: z.object({
      id: z.string(),
      date: z.string(),
      start_time: z.string(),
      end_time: z.string(),
    }),
    participants: z.array(
      z.object({
        last_name: z.string(),
        first_name: z.string(),
        license_number: z.string().nullable(),
      }),
    ),
  }),
})
