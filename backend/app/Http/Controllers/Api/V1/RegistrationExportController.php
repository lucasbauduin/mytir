<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\ExportRegistrationsRequest;
use App\Services\Audit\AuditTrail;
use App\Services\Registration\RegistrationExporter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Exports CSV/XLSX des inscriptions pour la gestion sportive ; générés en flux, jamais conservés. */
class RegistrationExportController extends Controller
{
    private const TYPES = [
        'csv' => 'text/csv; charset=UTF-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public function __invoke(ExportRegistrationsRequest $request, RegistrationExporter $exporter, AuditTrail $audit): StreamedResponse
    {
        $format = $request->validated('format');
        $filters = $request->filters();
        $includeCancelled = $request->boolean('include_cancelled');

        $audit->record(
            $request->user(), 'REGISTRATIONS_EXPORTED', 'registration_export', (string) Str::uuid7(),
            'Export des inscriptions au format '.strtoupper($format),
            null,
            ['format' => $format, 'filters' => $filters, 'include_cancelled' => $includeCancelled, 'rows' => $exporter->query($filters, $includeCancelled)->count()],
        );

        $date = CarbonImmutable::now()->timezone(AuditLogController::TIMEZONE)->format('Ymd');

        return response()->stream(
            fn () => $format === 'csv' ? $exporter->writeCsv($filters, $includeCancelled) : $exporter->writeXlsx($filters, $includeCancelled),
            200,
            [
                'Content-Type' => self::TYPES[$format],
                'Content-Disposition' => 'attachment; filename="inscriptions-'.$date.'.'.$format.'"',
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
