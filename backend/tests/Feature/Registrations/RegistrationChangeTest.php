<?php

use App\Enums\CompetitionStatus;
use App\Models\AuditLog;
use App\Models\Competition;
use App\Models\CompetitionDiscipline;
use App\Models\Discipline;
use App\Models\Registration;
use App\Models\Series;
use App\Models\ShootingRange;
use App\Models\SportSeason;
use App\Models\User;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
    $this->other = User::factory()->create();
    $this->season = SportSeason::factory()->between('2026-09-01', '2027-08-31')->create();
    $this->makeCompetition = fn (CompetitionStatus $s = CompetitionStatus::RegistrationsOpen) => Competition::factory()->status($s)->create([
        'shooting_range_id' => ShootingRange::factory()->create()->id, 'sport_season_id' => $this->season->id,
        'start_date' => '2027-03-06', 'end_date' => '2027-03-07',
    ]);
    $this->competition = ($this->makeCompetition)();
    $this->link = CompetitionDiscipline::create(['competition_id' => $this->competition->id, 'discipline_id' => Discipline::factory()->create()->id]);
    $this->series = fn (array $a = [], ?CompetitionDiscipline $l = null) => Series::factory()->create(array_merge([
        'competition_discipline_id' => ($l ?? $this->link)->id, 'created_by' => $this->manager->id,
        'date' => '2027-03-06', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 2,
    ], $a));
    $this->reg = fn (Series $s, ?User $u = null) => Registration::factory()->create(['user_id' => ($u ?? $this->competitor)->id, 'series_id' => $s->id]);
    $this->change = fn (User $actor, Registration $r, Series $to, array $body = []) => $this->actingAs($actor)
        ->postJson("/api/v1/registrations/{$r->uuid}/change", ['series_id' => $to->uuid, ...$body]);
});

it('changes the series atomically and links the new registration', function () {
    $from = ($this->series)();
    $to = ($this->series)(['start_time' => '11:00', 'end_time' => '12:00']);
    $old = ($this->reg)($from);

    ($this->change)($this->competitor, $old, $to)->assertCreated()
        ->assertJsonPath('data.status', 'CONFIRMED')
        ->assertJsonPath('data.series.id', $to->uuid)
        ->assertJsonPath('data.previous_registration_id', $old->uuid);

    $old->refresh();
    $new = Registration::where('series_id', $to->id)->sole();
    expect($old->status->value)->toBe('CANCELLED')->and($old->cancellation_reason)->toBe('USER_REQUEST')
        ->and($old->cancelled_by)->toBe($this->competitor->id)
        ->and($new->previous_registration_id)->toBe($old->id)->and($new->created_by)->toBe($this->competitor->id);

    $log = AuditLog::where('action', 'REGISTRATION_SERIES_CHANGED')->sole();
    expect($log->entity_id)->toBe($new->uuid)->and($log->old_values['series_id'])->toBe($from->uuid)
        ->and($log->new_values['series_id'])->toBe($to->uuid);
    expect(AuditLog::where('action', 'REGISTRATION_CORRECTION')->count())->toBe(0);
});

it('uses MANAGEMENT_REQUEST when sports management changes a competitor registration', function () {
    $old = ($this->reg)(($this->series)());
    $to = ($this->series)(['start_time' => '11:00', 'end_time' => '12:00']);

    ($this->change)($this->manager, $old, $to)->assertCreated();
    expect($old->refresh()->cancellation_reason)->toBe('MANAGEMENT_REQUEST')
        ->and(Registration::where('series_id', $to->id)->sole()->user_id)->toBe($this->competitor->id);
});

it('ignores the replaced registration when checking overlaps but not the others', function () {
    $from = ($this->series)();
    $overlapping = ($this->series)(['start_time' => '09:30', 'end_time' => '10:30']);
    $old = ($this->reg)($from);
    ($this->change)($this->competitor, $old, $overlapping)->assertCreated();

    $blocker = ($this->series)(['start_time' => '14:00', 'end_time' => '15:00']);
    ($this->reg)($blocker);
    $target = ($this->series)(['start_time' => '14:30', 'end_time' => '15:30']);
    $current = Registration::where('series_id', $overlapping->id)->sole();
    ($this->change)($this->competitor, $current, $target)->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_OVERLAP');
});

it('leaves everything untouched when a validation fails', function (string $code) {
    $from = ($this->series)();
    $old = ($this->reg)($from);
    $to = match ($code) {
        'REGISTRATION_SERIES_FULL' => tap(($this->series)(['start_time' => '11:00', 'end_time' => '12:00', 'capacity' => 1]), fn ($s) => ($this->reg)($s, $this->other)),
        'REGISTRATION_SERIES_CANCELLED' => ($this->series)(['start_time' => '11:00', 'end_time' => '12:00', 'is_cancelled' => true]),
        'REGISTRATION_CHANGE_SAME_SERIES' => $from,
        'REGISTRATION_DUPLICATE' => tap(($this->series)(['start_time' => '11:00', 'end_time' => '12:00']), fn ($s) => ($this->reg)($s)),
        'REGISTRATION_CHANGE_DIFFERENT_COMPETITION' => ($this->series)(['start_time' => '11:00', 'end_time' => '12:00'], CompetitionDiscipline::create([
            'competition_id' => ($this->makeCompetition)()->id, 'discipline_id' => Discipline::factory()->create()->id,
        ])),
    };
    $before = Registration::count();

    ($this->change)($this->competitor, $old, $to)->assertUnprocessable()->assertJsonPath('code', $code);

    expect(Registration::count())->toBe($before)->and($old->refresh()->status->value)->toBe('CONFIRMED')
        ->and(AuditLog::where('action', 'REGISTRATION_SERIES_CHANGED')->count())->toBe(0);
})->with([
    'REGISTRATION_SERIES_FULL', 'REGISTRATION_SERIES_CANCELLED', 'REGISTRATION_CHANGE_SAME_SERIES',
    'REGISTRATION_DUPLICATE', 'REGISTRATION_CHANGE_DIFFERENT_COMPETITION',
]);

it('refuses cancelled registrations, inactive competitors and closed competitions for ordinary changes', function () {
    $from = ($this->series)();
    $to = ($this->series)(['start_time' => '11:00', 'end_time' => '12:00']);

    $cancelled = Registration::factory()->cancelled()->create(['user_id' => $this->competitor->id, 'series_id' => $from->id]);
    ($this->change)($this->competitor, $cancelled, $to)->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_ALREADY_CANCELLED');

    $old = ($this->reg)($from);
    $this->competition->forceFill(['status' => CompetitionStatus::RegistrationsClosed])->save();
    ($this->change)($this->competitor, $old, $to)->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_NOT_OPEN');
    ($this->change)($this->manager, $old, $to)->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_NOT_OPEN');

    $this->competition->forceFill(['status' => CompetitionStatus::RegistrationsOpen])->save();
    $this->competitor->forceFill(['status' => 'DISABLED'])->save();
    ($this->change)($this->manager, $old, $to)->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_COMPETITOR_INACTIVE');
});

it('enforces roles on change', function () {
    $old = ($this->reg)(($this->series)());
    $to = ($this->series)(['start_time' => '11:00', 'end_time' => '12:00']);

    $this->postJson("/api/v1/registrations/{$old->uuid}/change", ['series_id' => $to->uuid])->assertUnauthorized();
    ($this->change)($this->other, $old, $to)->assertNotFound();
    $this->actingAs($this->competitor)->postJson("/api/v1/registrations/{$old->uuid}/change", [])->assertUnprocessable();
    expect($old->refresh()->status->value)->toBe('CONFIRMED');
});

it('allows an exceptional correction after closing with confirmation and justification, and audits it', function () {
    $this->competition->forceFill(['status' => CompetitionStatus::RegistrationsClosed])->save();
    $from = ($this->series)();
    $to = ($this->series)(['start_time' => '11:00', 'end_time' => '12:00']);
    $old = ($this->reg)($from);
    $body = ['exceptional_correction' => true, 'justification' => 'Erreur de saisie constatée au stand'];

    ($this->change)($this->manager, $old, $to, $body)->assertCreated();
    $log = AuditLog::where('action', 'REGISTRATION_CORRECTION')->sole();
    expect($log->new_values['operation'])->toBe('CHANGE_SERIES')->and($log->new_values['justification'])->toBe('Erreur de saisie constatée au stand');

    $created = $this->actingAs($this->manager)->postJson("/api/v1/series/{$from->uuid}/registrations", ['user_id' => $this->other->uuid, ...$body])->assertCreated();
    $this->actingAs($this->manager)->postJson('/api/v1/registrations/'.$created->json('data.id').'/cancel', $body)->assertOk();
    expect(AuditLog::where('action', 'REGISTRATION_CORRECTION')->pluck('new_values')->pluck('operation')->all())
        ->toBe(['CHANGE_SERIES', 'CREATE', 'CANCEL']);
});

it('rejects invalid exceptional corrections', function () {
    $this->competition->forceFill(['status' => CompetitionStatus::RegistrationsClosed])->save();
    $old = ($this->reg)(($this->series)());
    $to = ($this->series)(['start_time' => '11:00', 'end_time' => '12:00']);

    // Sans confirmation ou sans justification : validation.
    ($this->change)($this->manager, $old, $to, ['exceptional_correction' => true])->assertUnprocessable()->assertJsonValidationErrors('justification');
    ($this->change)($this->manager, $old, $to, ['exceptional_correction' => true, 'justification' => '   '])->assertUnprocessable()->assertJsonValidationErrors('justification');
    ($this->change)($this->manager, $old, $to, ['justification' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('justification');
    // Réservé à la gestion sportive.
    ($this->change)($this->competitor, $old, $to, ['exceptional_correction' => true, 'justification' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('exceptional_correction');

    // Compétition ouverte : non applicable ; terminée ou annulée : refus.
    $this->competition->forceFill(['status' => CompetitionStatus::RegistrationsOpen])->save();
    ($this->change)($this->manager, $old, $to, ['exceptional_correction' => true, 'justification' => 'x'])->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_CORRECTION_NOT_APPLICABLE');
    foreach ([CompetitionStatus::Finished, CompetitionStatus::Cancelled] as $status) {
        $this->competition->forceFill(['status' => $status])->save();
        ($this->change)($this->manager, $old, $to, ['exceptional_correction' => true, 'justification' => 'x'])->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_CORRECTION_NOT_ALLOWED');
    }
    expect($old->refresh()->status->value)->toBe('CONFIRMED')->and(AuditLog::where('action', 'REGISTRATION_CORRECTION')->count())->toBe(0);
});

it('keeps capacity and integrity checks during an exceptional correction', function () {
    $this->competition->forceFill(['status' => CompetitionStatus::RegistrationsClosed])->save();
    $body = ['exceptional_correction' => true, 'justification' => 'Correction'];
    $full = ($this->series)(['capacity' => 1]);
    ($this->reg)($full, $this->other);

    $this->actingAs($this->manager)->postJson("/api/v1/series/{$full->uuid}/registrations", ['user_id' => $this->competitor->uuid, ...$body])
        ->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_SERIES_FULL');
    expect(AuditLog::where('action', 'REGISTRATION_CORRECTION')->count())->toBe(0);
});

it('rejects an ordinary cancellation after closing but accepts it with a correction', function () {
    $this->competition->forceFill(['status' => CompetitionStatus::RegistrationsClosed])->save();
    $registration = ($this->reg)(($this->series)());

    $this->actingAs($this->competitor)->postJson("/api/v1/registrations/{$registration->uuid}/cancel")->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_NOT_OPEN');
    $this->actingAs($this->manager)->postJson("/api/v1/registrations/{$registration->uuid}/cancel")->assertUnprocessable()->assertJsonPath('code', 'REGISTRATION_NOT_OPEN');
    $this->actingAs($this->manager)->postJson("/api/v1/registrations/{$registration->uuid}/cancel", ['exceptional_correction' => true, 'justification' => 'Désistement'])->assertOk();
    expect($registration->refresh()->cancellation_reason)->toBe('MANAGEMENT_REQUEST');
});

it('shows the series change in the competitor history without management data', function () {
    $old = ($this->reg)(($this->series)());
    $to = ($this->series)(['start_time' => '11:00', 'end_time' => '12:00']);
    ($this->change)($this->manager, $old, $to)->assertCreated();

    $rows = $this->actingAs($this->competitor)->getJson('/api/v1/me/registrations/history')->assertOk()->json('data');
    $types = collect($rows)->pluck('events')->flatten(1)->pluck('type')->all();
    expect($types)->toContain('SERIES_CHANGED');
    expect(json_encode($rows))->not->toContain('cancellation_comment');
});
