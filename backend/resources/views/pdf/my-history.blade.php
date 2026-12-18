<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Mon historique MyTir</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 18px; margin: 0 0 12px; }
        dl { margin: 0 0 14px; }
        dt { float: left; clear: left; width: 150px; font-weight: bold; }
        dd { margin: 0 0 3px 150px; }
        h2 { font-size: 13px; margin: 0 0 6px; }
        .event { margin: 0; padding: 4px 0; border-bottom: 1px solid #ccc; page-break-inside: avoid; }
    </style>
</head>
<body>
    <h1>Mon historique MyTir</h1>
    <dl>
        <dt>Nom</dt><dd>{{ $lastName }}</dd>
        <dt>Prénom</dt><dd>{{ $firstName }}</dd>
        <dt>Licence FFTir</dt><dd>{{ $licenseNumber }}</dd>
        <dt>Période couverte</dt><dd>{{ $periodStart === null ? 'Aucun événement' : 'Du '.$periodStart.' au '.$periodEnd }}</dd>
        <dt>Généré le</dt><dd>{{ $generatedAt }} (heure de Paris)</dd>
    </dl>
    <h2>Chronologie</h2>
    @php($count = 0)
    @foreach ($events as $event)
        @php($count++)
        @php($context = collect([
            $event['competition_name'],
            $event['discipline_name'],
            $event['series_date'] ? \Carbon\CarbonImmutable::parse($event['series_date'])->format('d/m/Y').($event['series_start_time'] ? ' '.$event['series_start_time'].'–'.$event['series_end_time'] : '') : null,
            $event['score'] !== null ? 'Score : '.$event['score'] : $event['detail'],
        ])->filter()->implode(' · '))
        <p class="event"><b>{{ \Carbon\CarbonImmutable::parse($event['occurred_at'])->timezone('Europe/Paris')->format('d/m/Y H:i') }} — {{ $event['type_label'] }}</b> ({{ $event['origin_label'] }})@if ($context)<br>{{ $context }}@endif</p>
    @endforeach
    @if ($count === 0)
        <p>Aucun événement</p>
    @endif
</body>
</html>
