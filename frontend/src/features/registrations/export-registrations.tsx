import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import type { RegistrationFilters } from '@/features/registrations/schemas'
import {
  useExportRegistrations,
  type ExportFormat,
} from '@/features/registrations/use-registrations'

function download(blob: Blob, format: ExportFormat) {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `inscriptions-${new Date().toISOString().slice(0, 10).replaceAll('-', '')}.${format}`
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}

export function ExportRegistrations({
  filters,
}: {
  filters: RegistrationFilters
}) {
  const [includeCancelled, setIncludeCancelled] = useState(false)
  const [done, setDone] = useState<ExportFormat | null>(null)
  const exporter = useExportRegistrations(filters)
  const run = (format: ExportFormat) => {
    setDone(null)
    exporter.mutate(
      { format, includeCancelled },
      {
        onSuccess: (blob) => {
          download(blob, format)
          setDone(format)
        },
      },
    )
  }

  return (
    <section
      aria-label="Export des inscriptions"
      className="flex flex-col gap-2 text-sm"
    >
      <div className="flex flex-wrap items-center gap-3">
        <label className="flex items-center gap-2">
          <input
            type="checkbox"
            checked={includeCancelled}
            onChange={(event) => setIncludeCancelled(event.target.checked)}
          />
          Inclure les inscriptions annulées
        </label>
        {(['csv', 'xlsx'] as const).map((format) => (
          <Button
            key={format}
            type="button"
            variant="outline"
            size="sm"
            disabled={exporter.isPending}
            aria-busy={exporter.isPending}
            onClick={() => run(format)}
          >
            Exporter en {format.toUpperCase()}
          </Button>
        ))}
      </div>
      <p>
        L’export reprend les filtres affichés (compétition, discipline, série,
        nom, prénom).
      </p>
      {exporter.isPending && <p role="status">Génération de l’export…</p>}
      {exporter.isError && (
        <p role="alert" className="text-destructive">
          {apiErrorMessage(exporter.error)}
        </p>
      )}
      {done && !exporter.isPending && (
        <p role="status">
          Export {done.toUpperCase()} téléchargé : inscriptions-AAAAMMJJ.{done}
        </p>
      )}
    </section>
  )
}
