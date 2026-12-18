import { keepPreviousData, useQuery } from '@tanstack/react-query'

import {
  auditActionsSchema,
  auditLogPageSchema,
  type AuditFilters,
} from '@/features/audit-logs/schemas'
import { apiGet } from '@/services/api'

const key = ['audit-logs'] as const

export function useAuditLogs(filters: AuditFilters, page: number) {
  const params = new URLSearchParams({ page: String(page) })
  if (filters.actor) params.set('actor', filters.actor)
  if (filters.action) params.set('action', filters.action)
  if (filters.entityType) params.set('entity_type', filters.entityType)
  if (filters.entityId) params.set('entity_id', filters.entityId)
  if (filters.from) params.set('from', filters.from)
  if (filters.to) params.set('to', filters.to)
  return useQuery({
    queryKey: [...key, params.toString()],
    queryFn: () =>
      apiGet(`/audit-logs?${params.toString()}`, auditLogPageSchema),
    placeholderData: keepPreviousData,
  })
}

export function useAuditActions() {
  return useQuery({
    queryKey: [...key, 'actions'],
    queryFn: () => apiGet('/audit-logs/actions', auditActionsSchema),
  })
}
