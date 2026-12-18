import { useState } from 'react'
import { Link } from 'react-router'

import { Button } from '@/components/ui/button'
import { ResultScoreField } from '@/features/attendance/result-score-field'
import { attendanceErrorMessage } from '@/features/attendance/attendance-errors'
import {
  attendanceLabels,
  attendanceStatuses,
  type AttendanceStatus,
} from '@/features/attendance/schemas'
import {
  useParticipants,
  useRecordAttendance,
} from '@/features/attendance/use-attendance'

export function SeriesParticipants({
  seriesId,
  sheetAvailable,
}: {
  seriesId: string
  sheetAvailable: boolean
}) {
  const [shown, setShown] = useState(false)
  const participants = useParticipants(seriesId, shown)
  const record = useRecordAttendance(seriesId)
  const open = participants.data?.meta.attendance_open ?? false
  const resultOpen = participants.data?.meta.result_open ?? false

  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap gap-2">
        <Button
          type="button"
          variant="outline"
          aria-expanded={shown}
          onClick={() => setShown(!shown)}
        >
          {shown ? 'Masquer les participants' : 'Participants et présence'}
        </Button>
        {sheetAvailable && (
          <Button asChild variant="outline">
            <Link to={`/series/${seriesId}/emargement`}>
              Feuille d’émargement
            </Link>
          </Button>
        )}
      </div>
      {shown && participants.isPending && (
        <p role="status">Chargement des participants…</p>
      )}
      {shown && participants.isError && (
        <p role="alert" className="text-destructive text-sm">
          {attendanceErrorMessage(participants.error)}
        </p>
      )}
      {shown && participants.data && (
        <>
          {participants.data.data.length === 0 ? (
            <p className="text-sm">Aucun participant inscrit.</p>
          ) : (
            <ul className="flex flex-col gap-1">
              {participants.data.data.map((item) => (
                <li
                  key={item.registration_id}
                  className="flex flex-wrap items-center gap-2 text-sm"
                >
                  <span>
                    {item.competitor.last_name} {item.competitor.first_name}
                    {item.competitor.license_number
                      ? ` · ${item.competitor.license_number}`
                      : ''}
                  </span>
                  <select
                    aria-label={`Présence de ${item.competitor.first_name} ${item.competitor.last_name}`}
                    className="border-input rounded-md border px-2 py-1"
                    value={item.attendance_status}
                    disabled={!open || record.isPending}
                    onChange={(event) =>
                      record.mutate({
                        registrationId: item.registration_id,
                        status: event.target.value as AttendanceStatus,
                      })
                    }
                  >
                    {attendanceStatuses.map((status) => (
                      <option key={status} value={status}>
                        {attendanceLabels[status]}
                      </option>
                    ))}
                  </select>
                  {item.attendance_status === 'PRESENT' && (
                    <ResultScoreField
                      key={`${item.registration_id}-${item.result?.score ?? ''}`}
                      seriesId={seriesId}
                      registrationId={item.registration_id}
                      name={`${item.competitor.first_name} ${item.competitor.last_name}`}
                      score={item.result?.score ?? null}
                      open={resultOpen}
                    />
                  )}
                </li>
              ))}
            </ul>
          )}
          {!open && (
            <p className="text-sm">
              La présence est saisissable uniquement lorsque les inscriptions
              sont closes (compétition non terminée, série non annulée).
            </p>
          )}
        </>
      )}
      {record.isError && (
        <p role="alert" className="text-destructive text-sm">
          {attendanceErrorMessage(record.error)}
        </p>
      )}
    </div>
  )
}
