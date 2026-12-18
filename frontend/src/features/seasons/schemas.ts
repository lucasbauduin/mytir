import { z } from 'zod'

export const seasonSchema = z.object({
  id: z.string(),
  name: z.string(),
  start_date: z.string(),
  end_date: z.string(),
  is_active: z.boolean(),
  has_started: z.boolean(),
})
export type Season = z.infer<typeof seasonSchema>

export const seasonResponseSchema = z.object({ data: seasonSchema })
export const seasonListSchema = z.object({ data: z.array(seasonSchema) })

export const ageCategorySchema = z.object({ id: z.string(), name: z.string() })
export type AgeCategory = z.infer<typeof ageCategorySchema>
export const ageCategoryResponseSchema = z.object({ data: ageCategorySchema })
export const ageCategoryListSchema = z.object({
  data: z.array(ageCategorySchema),
})

export const categoryRuleSchema = z.object({
  id: z.string(),
  code: z.string(),
  sex: z.enum(['M', 'F']),
  min_birth_date: z.string().nullable(),
  max_birth_date: z.string().nullable(),
  age_category: ageCategorySchema,
})
export type CategoryRule = z.infer<typeof categoryRuleSchema>
export const categoryRuleListSchema = z.object({
  data: z.array(categoryRuleSchema),
})
export const categoryRuleResponseSchema = z.object({ data: categoryRuleSchema })

export const seasonFormSchema = z
  .object({
    name: z.string().trim().min(1, 'Saisissez le nom.').max(80),
    start_date: z.string().min(1, 'Saisissez la date de début.'),
    end_date: z.string().min(1, 'Saisissez la date de fin.'),
    is_active: z.boolean(),
  })
  .refine((v) => !v.start_date || !v.end_date || v.start_date <= v.end_date, {
    path: ['end_date'],
    message: 'La fin doit être postérieure ou égale au début.',
  })
export type SeasonFormValues = z.infer<typeof seasonFormSchema>

export const ageCategoryFormSchema = z.object({
  name: z.string().trim().min(1, 'Saisissez le nom.').max(100),
})
export type AgeCategoryFormValues = z.infer<typeof ageCategoryFormSchema>

export const ruleFormSchema = z
  .object({
    age_category_id: z.string().min(1, 'Choisissez une catégorie.'),
    code: z.string().trim().min(1, 'Saisissez le code.').max(20),
    sex: z.enum(['M', 'F']),
    min_birth_date: z.string(),
    max_birth_date: z.string(),
  })
  .refine(
    (v) =>
      !v.min_birth_date ||
      !v.max_birth_date ||
      v.min_birth_date <= v.max_birth_date,
    {
      path: ['max_birth_date'],
      message: 'La borne maximale doit suivre la borne minimale.',
    },
  )
export type RuleFormValues = z.infer<typeof ruleFormSchema>

export const sexLabels = { M: 'Homme', F: 'Femme' } as const
