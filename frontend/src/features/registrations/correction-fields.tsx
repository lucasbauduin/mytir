import { type CorrectionState } from '@/features/registrations/correction'

const fieldClass =
  'border-input bg-background rounded-md border px-3 py-2 text-sm'

export function CorrectionFields({
  state,
  onChange,
}: {
  state: CorrectionState
  onChange: (state: CorrectionState) => void
}) {
  return (
    <div className="flex flex-col gap-2 rounded-md border border-amber-500 p-3">
      <p className="text-sm font-medium">
        Correction exceptionnelle : les inscriptions sont closes.
      </p>
      <textarea
        aria-label="Justification de la correction"
        placeholder="Justification (obligatoire)"
        maxLength={1000}
        className={fieldClass}
        value={state.justification}
        onChange={(event) =>
          onChange({ ...state, justification: event.target.value })
        }
      />
      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          checked={state.confirmed}
          onChange={(event) =>
            onChange({ ...state, confirmed: event.target.checked })
          }
        />
        Je confirme cette correction exceptionnelle
      </label>
    </div>
  )
}
