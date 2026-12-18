import { useState } from 'react'

import { Button } from '@/components/ui/button'
import {
  correctionBody,
  correctionReady,
  emptyCorrection,
} from '@/features/registrations/correction'
import { CorrectionFields } from '@/features/registrations/correction-fields'
import { registrationErrorMessage } from '@/features/registrations/registration-errors'
import { useCancelRegistration } from '@/features/registrations/use-registrations'

export function CancelRegistration({
  registrationId,
  manager,
  correction = false,
}: {
  registrationId: string
  manager: boolean
  correction?: boolean
}) {
  const [confirming, setConfirming] = useState(false)
  const [comment, setComment] = useState('')
  const [state, setState] = useState(emptyCorrection)
  const cancel = useCancelRegistration()

  if (!confirming) {
    return (
      <Button
        type="button"
        variant="outline"
        size="sm"
        onClick={() => setConfirming(true)}
      >
        Annuler l’inscription
      </Button>
    )
  }

  return (
    <div className="flex flex-col gap-2">
      <p className="text-sm">Confirmer l’annulation de cette inscription ?</p>
      {manager && (
        <textarea
          aria-label="Commentaire interne (facultatif)"
          placeholder="Commentaire interne (facultatif, non visible du compétiteur)"
          maxLength={1000}
          className="border-input bg-background rounded-md border px-3 py-2 text-sm"
          value={comment}
          onChange={(event) => setComment(event.target.value)}
        />
      )}
      {correction && <CorrectionFields state={state} onChange={setState} />}
      <div className="flex gap-2">
        <Button
          type="button"
          size="sm"
          disabled={cancel.isPending || !correctionReady(correction, state)}
          onClick={() =>
            cancel.mutate({
              registrationId,
              comment: comment.trim(),
              ...correctionBody(correction, state),
            })
          }
        >
          Confirmer l’annulation
        </Button>
        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() => setConfirming(false)}
        >
          Retour
        </Button>
      </div>
      {cancel.isError && (
        <p role="alert" className="text-destructive text-sm">
          {registrationErrorMessage(cancel.error)}
        </p>
      )}
    </div>
  )
}
