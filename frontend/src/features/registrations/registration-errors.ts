import { apiErrorMessage } from '@/features/account/api-error-message'
import { ApiError } from '@/services/api'

const messages: Record<string, string> = {
  REGISTRATION_USER_NOT_COMPETITOR:
    'Seul un compte compétiteur peut être inscrit à une série.',
  REGISTRATION_COMPETITOR_INACTIVE:
    'Le compétiteur doit avoir un compte actif.',
  REGISTRATION_NOT_OPEN:
    'Les inscriptions ne sont pas ouvertes pour cette compétition.',
  REGISTRATION_SERIES_CANCELLED: 'Cette série est annulée.',
  REGISTRATION_DUPLICATE: 'Le compétiteur est déjà inscrit à cette série.',
  REGISTRATION_SERIES_FULL: 'La capacité de cette série est atteinte.',
  REGISTRATION_ALREADY_CANCELLED: 'Cette inscription est déjà annulée.',
  REGISTRATION_CHANGE_SAME_SERIES:
    'La nouvelle série doit être différente de la série actuelle.',
  REGISTRATION_CHANGE_DIFFERENT_COMPETITION:
    'La nouvelle série doit appartenir à la même compétition.',
  REGISTRATION_CORRECTION_NOT_APPLICABLE:
    'La correction exceptionnelle n’est possible que pour une compétition aux inscriptions closes.',
  REGISTRATION_CORRECTION_NOT_ALLOWED:
    'Aucune correction exceptionnelle n’est possible pour cette compétition.',
  REGISTRATION_OVERLAP:
    'Le compétiteur est déjà inscrit à une série qui chevauche celle-ci.',
}

export function registrationErrorMessage(error: unknown): string {
  if (error instanceof ApiError && error.code) {
    const message = messages[error.code]
    if (message) return message
  }
  return apiErrorMessage(error)
}
