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
