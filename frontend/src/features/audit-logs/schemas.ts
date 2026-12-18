import { z } from 'zod'

const valuesSchema = z.record(z.string(), z.unknown()).nullable()

export const auditLogSchema = z.object({
  id: z.string(),
  actor: z
    .object({ id: z.string(), first_name: z.string(), last_name: z.string() })
    .nullable(),
  action: z.string(),
  entity_type: z.string(),
  entity_id: z.string(),
  description: z.string(),
  old_values: valuesSchema,
  new_values: valuesSchema,
  created_at: z.string().nullable(),
})

export const auditLogPageSchema = z.object({
  data: z.array(auditLogSchema),
  meta: z.object({
    current_page: z.number(),
    last_page: z.number(),
    total: z.number(),
  }),
})

export const auditActionsSchema = z.object({ data: z.array(z.string()) })

export type AuditLog = z.infer<typeof auditLogSchema>

export interface AuditFilters {
  actor: string
  action: string
  entityType: string
  entityId: string
  from: string
  to: string
}

export const emptyAuditFilters: AuditFilters = {
  actor: '',
  action: '',
  entityType: '',
  entityId: '',
  from: '',
  to: '',
}

export function formatAuditDate(value: string | null): string {
  if (!value) return ''
  return new Date(value).toLocaleString('fr-FR', {
    timeZone: 'Europe/Paris',
    dateStyle: 'short',
    timeStyle: 'medium',
  })
}
