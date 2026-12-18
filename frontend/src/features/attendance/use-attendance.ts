import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'

import {
  attendanceSheetSchema,
  attendanceUpdateSchema,
  participantsSchema,
  resultUpdateSchema,
  type AttendanceStatus,
} from '@/features/attendance/schemas'
import { apiGet, apiPatch, apiPut, ensureCsrfCookie } from '@/services/api'

export function useParticipants(seriesId: string, enabled = true) {
  return useQuery({
    queryKey: ['attendance', 'participants', seriesId],
    queryFn: () =>
      apiGet(
        `/series/${encodeURIComponent(seriesId)}/participants`,
        participantsSchema,
      ),
    enabled,
  })
}

export function useAttendanceSheet(seriesId: string) {
  return useQuery({
    queryKey: ['attendance', 'sheet', seriesId],
    queryFn: () =>
      apiGet(
        `/series/${encodeURIComponent(seriesId)}/attendance-sheet`,
        attendanceSheetSchema,
      ),
    retry: false,
  })
}

export function useRecordAttendance(seriesId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async ({
      registrationId,
      status,
    }: {
      registrationId: string
      status: AttendanceStatus
    }) => {
      await ensureCsrfCookie()
      return apiPatch(
        `/registrations/${encodeURIComponent(registrationId)}/attendance`,
        attendanceUpdateSchema,
        { attendance_status: status },
      )
    },
    onSettled: () =>
      queryClient.invalidateQueries({
        queryKey: ['attendance', 'participants', seriesId],
      }),
  })
}

export function useRecordResult(seriesId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async ({
      registrationId,
      score,
    }: {
      registrationId: string
      score: string
    }) => {
      await ensureCsrfCookie()
      return apiPut(
        `/registrations/${encodeURIComponent(registrationId)}/result`,
        resultUpdateSchema,
        { score },
      )
    },
    onSettled: () =>
      queryClient.invalidateQueries({
        queryKey: ['attendance', 'participants', seriesId],
      }),
  })
}
