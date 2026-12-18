<?php

namespace App\Services\Audit;

use App\Http\Resources\MyHistoryResource;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Generator;
use Illuminate\Http\Request;

/**
 * Export PDF de « Mon historique » (REGLES_METIER §13) : mêmes événements, libellés et origines que la vue
 * personnelle (liste blanche de PersonalHistory), généré en mémoire, jamais écrit sur disque.
 */
class PersonalHistoryPdf
{
    public const TIMEZONE = 'Europe/Paris';

    private const CHUNK_SIZE = 500;

    public function render(User $user, ?CarbonImmutable $now = null): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', resource_path('views/pdf'));

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4');
        $dompdf->loadHtml($this->html($user, $now));
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** Document HTML : toutes les valeurs sont échappées par Blade. */
    public function html(User $user, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();
        $bounds = PersonalHistory::query($user->id)->selectRaw('MIN(created_at) AS first_at, MAX(created_at) AS last_at')->toBase()->first();
        $format = fn (?string $value) => $value === null ? null : CarbonImmutable::parse($value)->timezone(self::TIMEZONE)->format('d/m/Y');

        return view('pdf.my-history', [
            'lastName' => $user->last_name,
            'firstName' => $user->first_name,
            'licenseNumber' => $user->license_number ?: 'Non renseignée',
            'periodStart' => $format($bounds->first_at ?? null),
            'periodEnd' => $format($bounds->last_at ?? null),
            'generatedAt' => $now->timezone(self::TIMEZONE)->format('d/m/Y à H:i'),
            'events' => $this->events($user),
        ])->render();
    }

    /** Lecture par lots, ordre chronologique ascendant : aucune troncature, mémoire bornée côté base. */
    private function events(User $user): Generator
    {
        $request = Request::create('/');
        $query = PersonalHistory::query($user->id)->orderBy('created_at')->orderBy('id');

        $offset = 0;
        do {
            $logs = (clone $query)->offset($offset)->limit(self::CHUNK_SIZE)->get();
            PersonalHistory::loadSeries($logs);
            foreach ($logs as $log) {
                /** @var AuditLog $log */
                yield (new MyHistoryResource($log))->toArray($request);
            }
            $offset += self::CHUNK_SIZE;
        } while ($logs->count() === self::CHUNK_SIZE);
    }
}
