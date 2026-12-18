import { z } from 'zod'

export const attendanceStatuses = ['NOT_RECORDED', 'PRESENT', 'ABSENT'] as const
export const attendanceStatusSchema = z.enum(attendanceStatuses)
export type AttendanceStatus = z.infer<typeof attendanceStatusSchema>

export const attendanceLabels: Record<AttendanceStatus, string> = {
  NOT_RECORDED: 'Non renseignée',
  PRESENT: 'Présent',
  ABSENT: 'Absent',
}

export const participantsSchema = z.object({
  data: z.array(
    z.object({
      registration_id: z.string(),
      attendance_status: attendanceStatusSchema,
      competitor: z.object({
        id: z.string(),
        first_name: z.string(),
        last_name: z.string(),
        license_number: z.string().nullable(),
      }),
    }),
  ),
  meta: z.object({ attendance_open: z.boolean() }),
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
