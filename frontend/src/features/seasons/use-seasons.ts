import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'

import {
  ageCategoryListSchema,
  ageCategoryResponseSchema,
  categoryRuleListSchema,
  categoryRuleResponseSchema,
  seasonListSchema,
  seasonResponseSchema,
  type AgeCategoryFormValues,
  type RuleFormValues,
  type SeasonFormValues,
} from '@/features/seasons/schemas'
import {
  apiDeleteEmpty,
  apiGet,
  apiPatch,
  apiPost,
  ensureCsrfCookie,
} from '@/services/api'

const seasonsKey = ['seasons'] as const
const categoriesKey = ['age-categories'] as const
const id = encodeURIComponent

export function useSeasons() {
  return useQuery({
    queryKey: [...seasonsKey, 'list'],
    queryFn: () => apiGet('/seasons?per_page=100', seasonListSchema),
  })
}

export function useSeason(seasonId: string) {
  return useQuery({
    queryKey: [...seasonsKey, 'detail', seasonId],
    queryFn: async () =>
      (await apiGet(`/seasons/${id(seasonId)}`, seasonResponseSchema)).data,
  })
}

export function useSaveSeason(seasonId?: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: Partial<SeasonFormValues>) => {
      await ensureCsrfCookie()
      return seasonId
        ? apiPatch(`/seasons/${id(seasonId)}`, seasonResponseSchema, values)
        : apiPost('/seasons', seasonResponseSchema, values)
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: seasonsKey }),
  })
}

export function useAgeCategories() {
  return useQuery({
    queryKey: categoriesKey,
    queryFn: () => apiGet('/age-categories', ageCategoryListSchema),
  })
}

export function useSaveAgeCategory(categoryId?: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: AgeCategoryFormValues) => {
      await ensureCsrfCookie()
      return categoryId
        ? apiPatch(
            `/age-categories/${id(categoryId)}`,
            ageCategoryResponseSchema,
            values,
          )
        : apiPost('/age-categories', ageCategoryResponseSchema, values)
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: categoriesKey }),
  })
}

export function useCategoryRules(seasonId: string) {
  return useQuery({
    queryKey: [...seasonsKey, 'rules', seasonId],
    queryFn: () =>
      apiGet(`/seasons/${id(seasonId)}/category-rules`, categoryRuleListSchema),
  })
}

export function useSaveRule(seasonId: string, ruleId?: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (values: RuleFormValues) => {
      await ensureCsrfCookie()
      const body = {
        ...values,
        min_birth_date: values.min_birth_date || null,
        max_birth_date: values.max_birth_date || null,
      }
      const base = `/seasons/${id(seasonId)}/category-rules`
      return ruleId
        ? apiPatch(`${base}/${id(ruleId)}`, categoryRuleResponseSchema, body)
        : apiPost(base, categoryRuleResponseSchema, body)
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: seasonsKey }),
  })
}

export function useDeleteRule(seasonId: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (ruleId: string) => {
      await ensureCsrfCookie()
      await apiDeleteEmpty(
        `/seasons/${id(seasonId)}/category-rules/${id(ruleId)}`,
      )
      return z.void().parse(undefined)
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: seasonsKey }),
  })
}
