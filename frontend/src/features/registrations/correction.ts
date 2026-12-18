export type CorrectionState = { confirmed: boolean; justification: string }

export const emptyCorrection: CorrectionState = {
  confirmed: false,
  justification: '',
}

/** Corps de requête de la correction exceptionnelle (REGLES_METIER §7.9), vide hors correction. */
export function correctionBody(
  active: boolean,
  state: CorrectionState,
): { exceptional_correction?: true; justification?: string } {
  return active
    ? {
        exceptional_correction: true,
        justification: state.justification.trim(),
      }
    : {}
}

export function correctionReady(active: boolean, state: CorrectionState) {
  return !active || (state.confirmed && state.justification.trim() !== '')
}
