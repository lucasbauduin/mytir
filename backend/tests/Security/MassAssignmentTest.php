<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Competition;
use App\Models\News;
use App\Models\Registration;
use App\Models\User;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->w = securityWorld();
});

it('ignores privileged fields sent to the profile endpoint', function () {
    $alice = $this->w->alice;
    $original = $alice->only(['uuid', 'email', 'license_number', 'birth_date', 'sex', 'created_at']);

    $this->actingAs($alice)->patchJson('/api/v1/me', [
        'first_name' => 'Alicia', 'last_name' => 'Archer', 'role' => 'SPORTS_MANAGEMENT', 'status' => 'DISABLED',
        'email' => 'pirate@example.test', 'uuid' => '00000000-0000-7000-8000-000000000000', 'id' => 999,
        'license_number' => '00000000', 'password' => 'Pirate-123456789', 'email_verified_at' => null, 'is_admin' => true,
    ])->assertOk();

    $alice->refresh();
    expect($alice->first_name)->toBe('Alicia')
        ->and($alice->role)->toBe(Role::Competitor)->and($alice->status)->toBe(UserStatus::Active)
        ->and($alice->only(['uuid', 'email', 'license_number', 'birth_date', 'sex', 'created_at']))->toEqual($original)
        ->and(Hash::check('Pirate-123456789', $alice->password))->toBeFalse();
});

it('ignores forged state when registering', function () {
    $w = $this->w;
    $this->actingAs($w->alice)->postJson("/api/v1/series/{$w->seriesB->uuid}/registrations", [
        'status' => 'CANCELLED', 'attendance_status' => 'PRESENT', 'created_by' => $w->bob->uuid,
        'user_id' => $w->alice->uuid, 'id' => 1, 'uuid' => '00000000-0000-7000-8000-000000000000', 'cancelled_at' => now()->toIso8601String(),
    ])->assertCreated();

    $registration = Registration::where('user_id', $w->alice->id)->where('series_id', $w->seriesB->id)->sole();
    expect($registration->status->value)->toBe('CONFIRMED')->and($registration->attendance_status->value)->toBe('NOT_RECORDED')
        ->and($registration->created_by)->toBe($w->alice->id)->and($registration->cancelled_at)->toBeNull()
        ->and($registration->uuid)->not->toBe('00000000-0000-7000-8000-000000000000');
});

it('ignores lifecycle and ownership fields when a manager creates and edits records', function () {
    $w = $this->w;
    $this->actingAs($w->manager);

    $news = $this->postJson('/api/v1/news', [
        'title' => 'Titre', 'content' => 'Texte', 'status' => 'PUBLISHED', 'published_at' => now()->toIso8601String(),
        'created_by' => $w->bob->uuid, 'uuid' => '00000000-0000-7000-8000-000000000000',
    ])->assertCreated()->json('data');
    $model = News::where('uuid', $news['id'])->sole();
    expect($model->status->value)->not->toBe('PUBLISHED')->and($model->created_by)->toBe($w->manager->id);

    $this->patchJson("/api/v1/competitions/{$w->competition->uuid}", [
        'name' => 'Renommée', 'status' => 'FINISHED', 'created_by' => $w->bob->uuid, 'is_archived' => true, 'sport_season_id' => 999,
    ])->assertOk();
    $competition = Competition::find($w->competition->id);
    expect($competition->name)->toBe('Renommée')->and($competition->status->value)->toBe('REGISTRATIONS_OPEN')
        ->and($competition->created_by)->toBe($w->competition->created_by);
});

it('does not let a manager mass assign credentials or status through the user update', function () {
    $w = $this->w;
    $this->actingAs($w->manager)->patchJson("/api/v1/users/{$w->bob->uuid}", [
        'first_name' => 'Robert', 'password' => 'Pirate-123456789', 'status' => 'DISABLED', 'email' => 'x@example.test',
        'uuid' => '00000000-0000-7000-8000-000000000000',
    ])->assertOk();

    $bob = $w->bob->refresh();
    expect($bob->first_name)->toBe('Robert')->and($bob->status)->toBe(UserStatus::Active)->and($bob->email)->toBe('bob@example.test')
        ->and(Hash::check('Pirate-123456789', $bob->password))->toBeFalse()->and(User::where('uuid', '00000000-0000-7000-8000-000000000000')->exists())->toBeFalse();
});
