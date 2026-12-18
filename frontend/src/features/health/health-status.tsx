import { Button } from '@/components/ui/button'
import { Card, CardContent, CardTitle } from '@/components/ui/card'
import { useHealth } from '@/features/health/use-health'

export function HealthStatus() {
  const { data, error, isPending, isError, refetch, isFetching } = useHealth()

  return (
    <Card aria-live="polite">
      <CardTitle>État du service</CardTitle>
      <CardContent className="text-sm">
        {isPending && <p>Vérification de l’API en cours…</p>}
        {isError && (
          <div className="flex flex-col items-start gap-3" role="alert">
            <p className="text-destructive">
              L’API est inaccessible
              {error instanceof Error ? ` (${error.message})` : ''}.
            </p>
            <Button
              variant="outline"
              size="sm"
              onClick={() => void refetch()}
              disabled={isFetching}
            >
              Réessayer
            </Button>
          </div>
        )}
        {data && (
          <p>
            API :{' '}
            <strong>
              {data.status === 'ok' ? 'opérationnelle' : 'dégradée'}
            </strong>
            {' · '}
            Base de données :{' '}
            <strong>
              {data.database === 'up' ? 'connectée' : 'indisponible'}
            </strong>
          </p>
        )}
      </CardContent>
    </Card>
  )
}
