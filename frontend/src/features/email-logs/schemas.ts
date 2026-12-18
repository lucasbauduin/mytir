import { z } from 'zod'

export const emailLogSchema = z.object({
  id: z.string(),
  recipient: z.string(),
  subject: z.string(),
  type: z.string(),
  status: z.enum(['PENDING', 'SENT', 'FAILED']),
  error_message: z.string().nullable(),
  attempt_count: z.number(),
  sent_at: z.string().nullable(),
  created_at: z.string().nullable(),
})

export const emailLogPageSchema = z.object({
  data: z.array(emailLogSchema),
  meta: z.object({
    current_page: z.number(),
    last_page: z.number(),
    total: z.number(),
  }),
})

export const emailLogResponseSchema = z.object({ data: emailLogSchema })

export type EmailLog = z.infer<typeof emailLogSchema>

export const emailStatusLabels = {
  PENDING: 'En attente',
  SENT: 'Envoyé',
  FAILED: 'Échec',
} as const

export const emailTypeLabels: Record<string, string> = {
  INVITATION: 'Invitation',
  PASSWORD_RESET: 'Réinitialisation du mot de passe',
  EMAIL_CHANGE_CONFIRMATION: "Confirmation de changement d'e-mail",
  EMAIL_CHANGED_NOTICE: "Avis de changement d'e-mail",
  NEWS_ANNOUNCEMENT: 'Annonce d’actualité',
  REGISTRATION_CREATED_BY_MANAGEMENT:
    'Inscription créée par la gestion sportive',
  REGISTRATION_CANCELLED_BY_COMPETITOR: 'Annulation par le compétiteur',
  REGISTRATION_CANCELLED_BY_MANAGEMENT: 'Annulation par la gestion sportive',
  REGISTRATION_SERIES_CHANGED: 'Changement de série',
  SERIES_CANCELLED: 'Série annulée',
  COMPETITION_CANCELLED: 'Compétition annulée',
  COMPETITOR_DEACTIVATED: 'Compétiteur désactivé',
  REMINDER_7_DAYS: 'Rappel à 7 jours',
  REMINDER_48_HOURS: 'Rappel à 48 heures',
  REMINDER_EVENING_BEFORE: 'Rappel la veille au soir',
}
