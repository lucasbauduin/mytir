import { useState } from 'react'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { RuleForm } from '@/features/seasons/rule-form'
import { formatDate } from '@/features/seasons/format'
import { sexLabels, type Season } from '@/features/seasons/schemas'
import { useCategoryRules, useDeleteRule } from '@/features/seasons/use-seasons'

function range(min: string | null, max: string | null): string {
  if (!min && !max) return 'toutes dates de naissance'
  if (!min) return `nés jusqu’au ${formatDate(max!)}`
  if (!max) return `nés à partir du ${formatDate(min)}`
  return `nés du ${formatDate(min)} au ${formatDate(max)}`
}

/** Les règles d’une saison commencée ou passée sont consultables mais figées. */
export function RuleList({ season }: { season: Season }) {
  const rules = useCategoryRules(season.id)
  const remove = useDeleteRule(season.id)
  const [editing, setEditing] = useState<string | null>(null)

  if (rules.isPending) return <p role="status">Chargement…</p>
  if (rules.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(rules.error)}
      </p>
    )
  }

  return (
    <div className="flex flex-col gap-4">
      {season.has_started && (
        <p className="text-muted-foreground text-sm">
          Cette saison a commencé : ses règles sont conservées et ne peuvent
          plus être modifiées.
        </p>
      )}
      {rules.data.data.length === 0 && (
        <p role="status">Aucune règle pour cette saison.</p>
      )}
      <ul className="flex flex-col gap-3">
        {rules.data.data.map((rule) => (
          <li key={rule.id} className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span>
                <strong>{rule.code}</strong> · {rule.age_category.name} ·{' '}
                {sexLabels[rule.sex]} ·{' '}
                {range(rule.min_birth_date, rule.max_birth_date)}
              </span>
              {!season.has_started && (
                <span className="flex flex-wrap gap-2">
                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() =>
                      setEditing(editing === rule.id ? null : rule.id)
                    }
                  >
                    Modifier
                  </Button>
                  <Button
                    size="sm"
                    variant="outline"
                    disabled={remove.isPending}
                    onClick={() => remove.mutate(rule.id)}
                  >
                    Supprimer
                  </Button>
                </span>
              )}
            </div>
            {editing === rule.id && (
              <RuleForm
                seasonId={season.id}
                rule={rule}
                onSaved={() => setEditing(null)}
              />
            )}
          </li>
        ))}
      </ul>
      {remove.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(remove.error)}
        </p>
      )}
      {!season.has_started && <RuleForm seasonId={season.id} />}
    </div>
  )
}
