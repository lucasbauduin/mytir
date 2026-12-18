<?php

namespace App\Services\Registration;

use App\Enums\RegistrationStatus;
use App\Models\Registration;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Query\Builder as BaseBuilder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Exports CSV et XLSX des inscriptions (REGLES_METIER §12). Le contenu est écrit en flux vers la sortie,
 * lu par lots de 500 ; aucun fichier d'export n'est conservé (openspout utilise un dossier temporaire
 * système le temps de la génération XLSX, supprimé à la fermeture).
 */
class RegistrationExporter
{
    public const FORMATS = ['csv', 'xlsx'];

    private const CHUNK = 500;

    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /** @return list<string> */
    public static function headers(bool $includeCancelled): array
    {
        $headers = ['Nom', 'Prénom', 'Licence FFTir', 'Compétition', 'Discipline', 'Série'];

        return $includeCancelled ? [...$headers, 'Statut'] : $headers;
    }

    /** Neutralise l'injection de formules tableur : une apostrophe précède toute valeur à risque. */
    public static function sanitize(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], self::FORMULA_PREFIXES, true) ? "'".$value : $value;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return BaseBuilder
     */
    public function query(array $filters, bool $includeCancelled)
    {
        $query = Registration::query()
            ->join('series', 'series.id', '=', 'registrations.series_id')
            ->join('competition_disciplines', 'competition_disciplines.id', '=', 'series.competition_discipline_id')
            ->join('competitions', 'competitions.id', '=', 'competition_disciplines.competition_id')
            ->join('disciplines', 'disciplines.id', '=', 'competition_disciplines.discipline_id')
            ->join('users', 'users.id', '=', 'registrations.user_id')
            ->when(! $includeCancelled, fn ($q) => $q->where('registrations.status', RegistrationStatus::Confirmed->value));

        return RegistrationFilters::apply($query, $filters)
            ->select([
                'users.last_name', 'users.first_name', 'users.license_number',
                'competitions.name as competition', 'disciplines.name as discipline',
                'series.date', 'series.start_time', 'series.end_time', 'registrations.status',
            ])
            ->orderBy('series.date')->orderBy('series.start_time')
            ->orderBy('users.last_name')->orderBy('users.first_name')->orderBy('registrations.id')
            ->toBase();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Generator<int, list<string>>
     */
    public function rows(array $filters, bool $includeCancelled): Generator
    {
        foreach ($this->query($filters, $includeCancelled)->lazy(self::CHUNK) as $r) {
            $row = [
                $r->last_name, $r->first_name, $r->license_number, $r->competition, $r->discipline,
                CarbonImmutable::parse($r->date)->format('d/m/Y').' '.substr((string) $r->start_time, 0, 5).'-'.substr((string) $r->end_time, 0, 5),
            ];
            if ($includeCancelled) {
                $row[] = $r->status === RegistrationStatus::Cancelled->value ? 'Annulée' : 'Confirmée';
            }

            yield array_map(self::sanitize(...), $row);
        }
    }

    /** @param  array<string, mixed>  $filters */
    public function writeCsv(array $filters, bool $includeCancelled): void
    {
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map(self::sanitize(...), self::headers($includeCancelled)), ';', '"', '', "\r\n");
        foreach ($this->rows($filters, $includeCancelled) as $row) {
            fputcsv($out, $row, ';', '"', '', "\r\n");
        }
        fclose($out);
    }

    /** @param  array<string, mixed>  $filters */
    public function writeXlsx(array $filters, bool $includeCancelled): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile('php://output');
        $writer->addRow(Row::fromValues(self::headers($includeCancelled)));
        foreach ($this->rows($filters, $includeCancelled) as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();
    }
}
