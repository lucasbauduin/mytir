import { apiErrorMessage } from '@/features/account/api-error-message'
import { ApiError } from '@/services/api'

const messages: Record<string, string> = {
  COMPETITION_TRANSITION_NOT_ALLOWED:
    'Ce changement de statut n’est pas autorisé depuis le statut actuel.',
  COMPETITION_PUBLISH_REQUIRES_DISCIPLINE:
    'Ajoutez au moins une discipline avant de publier la compétition.',
  COMPETITION_DRAFT_HAS_REGISTRATIONS:
    'Retour en brouillon impossible : des inscriptions existent.',
  COMPETITION_FINISH_ATTENDANCE_INCOMPLETE:
    'Fin impossible : toutes les inscriptions confirmées doivent avoir une présence « Présent » ou « Absent ».',
  COMPETITION_FINISH_RESULT_MISSING:
    'Fin impossible : chaque compétiteur présent doit avoir un résultat.',
  COMPETITION_FINISH_CONDITIONS_UNMET:
    'Les conditions de fin de la compétition ne sont pas remplies.',
  COMPETITION_ARCHIVE_NOT_ALLOWED:
    'Seule une compétition terminée ou annulée peut être archivée.',
  COMPETITION_ALREADY_ARCHIVED: 'Cette compétition est déjà archivée.',
  COMPETITION_NOT_ARCHIVED: 'Cette compétition n’est pas archivée.',
  COMPETITION_DELETE_NOT_ALLOWED:
    'Seul un brouillon sans inscription, série ni historique peut être supprimé.',
  COMPETITION_DISCIPLINE_HAS_SERIES:
    'Cette discipline ne peut pas être retirée : des séries y sont rattachées.',
  COMPETITION_DATES_EXCLUDE_SERIES:
    'Les nouvelles dates excluent des séries existantes.',
}

export function lifecycleErrorMessage(error: unknown): string {
  if (error instanceof ApiError && error.code) {
    const message = messages[error.code]
    if (message) return message
  }
  return apiErrorMessage(error)
}
