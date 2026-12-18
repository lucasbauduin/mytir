import { apiErrorMessage } from '@/features/account/api-error-message'
import { ApiError } from '@/services/api'

const messages: Record<string, string> = {
  NEWS_TRANSITION_NOT_ALLOWED:
    'Ce changement n’est pas possible depuis le statut actuel de l’actualité.',
  NEWS_DELETE_NOT_ALLOWED:
    'Seul un brouillon jamais publié peut être supprimé.',
}

export function newsErrorMessage(error: unknown): string {
  if (error instanceof ApiError && error.code) {
    const message = messages[error.code]
    if (message) return message
  }
  return apiErrorMessage(error)
}
