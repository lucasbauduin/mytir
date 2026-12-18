import { useParams } from 'react-router'

import { AttendanceSheet } from '@/features/attendance/attendance-sheet'

export function AttendanceSheetPage() {
  const { id } = useParams()
  return id ? <AttendanceSheet seriesId={id} /> : null
}
