<?php

use App\Models\User;
use App\Services\Notification\InternalNotifier;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
});

it('lists only the recipient notifications and keeps them unread until consulted', function () {
    $notifier = app(InternalNotifier::class);
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $mine = $notifier->notify($alice, 'TEST', 'Titre', 'Message', '/competitions');
    $notifier->notify($bob, 'TEST', 'Autre', 'Secret');

    $this->actingAs($alice)->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Titre')->assertJsonPath('data.0.read_at', null);
    $this->actingAs($alice)->getJson('/api/v1/notifications')->assertJsonPath('data.0.read_at', null);
    $this->actingAs($alice)->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 1);

    $this->actingAs($alice)->postJson('/api/v1/notifications/'.$mine->id.'/read')->assertOk()
        ->assertJsonPath('data.read_at', fn ($v) => $v !== null);
    $this->actingAs($alice)->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 0);
    $this->actingAs($alice)->getJson('/api/v1/notifications?unread=1')->assertJsonCount(0, 'data');
});

it('hides notifications of other users, even from sports management', function () {
    $alice = User::factory()->create();
    $notification = app(InternalNotifier::class)->notify($alice, 'TEST', 'Privé', 'Message');

    foreach ([User::factory()->create(), User::factory()->manager()->create()] as $other) {
        $this->actingAs($other)->postJson('/api/v1/notifications/'.$notification->id.'/read')->assertNotFound();
        $this->actingAs($other)->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
    }
    expect($notification->refresh()->read_at)->toBeNull();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/notifications')->assertUnauthorized();
});
