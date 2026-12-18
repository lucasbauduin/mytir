import { ApiError } from '@/services/api'

/** Message d'erreur lisible : détail serveur explicite (422/429) ou message générique. */
export function apiErrorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 429) {
      return 'Trop de tentatives. Réessayez dans quelques instants.'
    }
    const first = Object.values(error.fieldErrors)[0]?.[0]
    if (error.status === 422) return first ?? error.message
    if (error.code === 'REAUTH_REQUIRED') {
      return 'Confirmez votre mot de passe pour continuer.'
    }
  }
  return 'Une erreur est survenue. Réessayez plus tard.'
}

export function isReauthRequired(error: unknown): boolean {
  return error instanceof ApiError && error.code === 'REAUTH_REQUIRED'
}
