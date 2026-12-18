import type { CategoryResult } from '@/features/auth/schemas'

/** Catégorie FFTir calculée ; « non calculée » si les données ou règles manquent. */
export function CategoryDisplay({ category }: { category?: CategoryResult }) {
  const computed = category?.status === 'computed'

  return (
    <p className="text-sm">
      Catégorie :{' '}
      {computed ? (
        <strong>
          {category.code} · {category.name}
        </strong>
      ) : (
        <span>non calculée</span>
      )}
      {category?.season && (
        <span className="text-muted-foreground"> ({category.season.name})</span>
      )}
    </p>
  )
}
