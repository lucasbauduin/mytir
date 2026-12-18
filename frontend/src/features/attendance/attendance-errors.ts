import { apiErrorMessage } from '@/features/account/api-error-message'
import { ApiError } from '@/services/api'

const messages: Record<string, string> = {
  ATTENDANCE_COMPETITION_CANCELLED: 'Cette compétition est annulée.',
  ATTENDANCE_COMPETITION_FINISHED:
    'Cette compétition est terminée : les présences sont figées.',
  ATTENDANCE_SERIES_CANCELLED: 'Cette série est annulée.',
  ATTENDANCE_REGISTRATION_CANCELLED: 'Cette inscription est annulée.',
  ATTENDANCE_NOT_OPEN:
    'La présence se saisit une fois les inscriptions closes.',
  ATTENDANCE_RESULT_EXISTS:
    'Un résultat existe pour cette inscription : la présence ne peut plus quitter « Présent ».',
  RESULT_COMPETITION_CANCELLED: 'Cette compétition est annulée.',
  RESULT_COMPETITION_FINISHED:
    'Cette compétition est terminée : les résultats sont figés.',
  RESULT_SERIES_CANCELLED: 'Cette série est annulée.',
  RESULT_REGISTRATION_CANCELLED: 'Cette inscription est annulée.',
  RESULT_NOT_OPEN: 'Le résultat se saisit une fois les inscriptions closes.',
  RESULT_ATTENDANCE_NOT_PRESENT:
    'Un résultat n’est possible que pour un compétiteur présent.',
  ATTENDANCE_SHEET_NOT_AVAILABLE:
    'La feuille d’émargement est disponible une fois les inscriptions closes, pour une série non annulée.',
}

export function attendanceErrorMessage(error: unknown): string {
  if (error instanceof ApiError && error.code) {
    const message = messages[error.code]
    if (message) return message
  }
  return apiErrorMessage(error)
}
