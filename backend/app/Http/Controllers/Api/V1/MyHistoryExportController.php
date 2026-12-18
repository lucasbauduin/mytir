<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Audit\PersonalHistoryPdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Export PDF de l'historique intégral du seul utilisateur authentifié ; rien n'est stocké. */
class MyHistoryExportController extends Controller
{
    public function __invoke(Request $request, PersonalHistoryPdf $pdf): Response
    {
        $now = CarbonImmutable::now();

        return response($pdf->render($request->user(), $now), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="mon-historique-mytir-'.$now->timezone(PersonalHistoryPdf::TIMEZONE)->format('Ymd').'.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
