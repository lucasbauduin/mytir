import { apiErrorMessage } from '@/features/account/api-error-message'
import { ApiError } from '@/services/api'

const messages: Record<string, string> = {
  SERIES_COMPETITION_CLOSED:
    'La compétition est terminée ou annulée : ses séries ne sont plus modifiables.',
  SERIES_DISCIPLINE_NOT_IN_COMPETITION:
    'Cette discipline n’est pas associée à la compétition.',
  SERIES_DATE_OUTSIDE_COMPETITION:
    'La date doit être comprise dans les dates de la compétition.',
  SERIES_TIME_RANGE_INVALID:
    'L’heure de fin doit être postérieure à l’heure de début.',
  SERIES_OVERLAP:
    'Cette série chevauche une autre série de la même discipline.',
  SERIES_CANCELLED_NOT_EDITABLE: 'Une série annulée n’est plus modifiable.',
  SERIES_ALREADY_CANCELLED: 'Cette série est déjà annulée.',
  SERIES_HAS_REGISTRATION_HISTORY:
    'Cette série ne peut pas être supprimée : des inscriptions, même annulées, y sont rattachées.',
  SERIES_SCHEDULE_LOCKED:
    'La date et les horaires ne sont plus modifiables : des inscriptions sont confirmées.',
  SERIES_CAPACITY_BELOW_REGISTRATIONS:
    'La capacité ne peut pas être inférieure au nombre d’inscriptions confirmées.',
}

export function seriesErrorMessage(error: unknown): string {
  if (error instanceof ApiError && error.code) {
    const message = messages[error.code]
    if (message) return message
  }
  return apiErrorMessage(error)
}
