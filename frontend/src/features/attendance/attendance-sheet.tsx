import { useNavigate } from 'react-router'

import { TableScroll } from '@/components/ui/table-scroll'
import { Button } from '@/components/ui/button'
import { attendanceErrorMessage } from '@/features/attendance/attendance-errors'
import { useAttendanceSheet } from '@/features/attendance/use-attendance'
import { formatDate } from '@/features/seasons/format'

export function AttendanceSheet({ seriesId }: { seriesId: string }) {
  const sheet = useAttendanceSheet(seriesId)
  const navigate = useNavigate()

  if (sheet.isPending) return <p role="status">Chargement…</p>
  if (sheet.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {attendanceErrorMessage(sheet.error)}
      </p>
    )
  }

  const { competition, discipline, series, participants } = sheet.data.data
  return (
    <main className="mx-auto flex max-w-4xl flex-col gap-4 p-4 text-black sm:p-6 print:max-w-none print:p-0">
      <div className="flex flex-wrap gap-2 print:hidden">
        <Button type="button" onClick={() => window.print()}>
          Imprimer
        </Button>
        <Button type="button" variant="outline" onClick={() => navigate(-1)}>
          Retour
        </Button>
      </div>
      <header>
        <h1 className="text-xl font-semibold">
          Feuille d’émargement — {competition.name}
        </h1>
        <p>
          {discipline.name} · {formatDate(series.date)} · {series.start_time}–
          {series.end_time}
        </p>
      </header>
      <TableScroll
        label="Participants de la série"
        className="print:overflow-visible"
      >
        <table className="w-full min-w-[32rem] border-collapse text-sm print:min-w-0">
          <thead className="print:table-header-group">
            <tr>
              {['Nom', 'Prénom', 'Licence', 'Signature / présence'].map((h) => (
                <th key={h} className="border border-black p-2 text-left">
                  {h}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {participants.map((p, index) => (
              <tr key={index} className="break-inside-avoid print:h-14">
                <td className="border border-black p-2">{p.last_name}</td>
                <td className="border border-black p-2">{p.first_name}</td>
                <td className="border border-black p-2">
                  {p.license_number ?? ''}
                </td>
                <td className="h-12 w-1/3 min-w-40 border border-black p-2" />
              </tr>
            ))}
          </tbody>
        </table>
      </TableScroll>
      {participants.length === 0 && <p>Aucun participant inscrit.</p>}
    </main>
  )
}
