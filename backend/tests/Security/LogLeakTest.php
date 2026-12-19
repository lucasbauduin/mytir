<?php

use App\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Cache::flush();
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) {
        $this->logs[] = $e->message.' '.json_encode($e->context);
    });
});

it('never writes passwords, tokens or the submitted email to the logs on sensitive flows', function () {
    $user = User::factory()->create(['email' => 'secret.user@example.test']);
    $password = 'Mot-de-passe-Secret-99';

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $password])->assertUnprocessable();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'mot-de-passe-test-12'])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertSuccessful();
    $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'token' => 'JETON-SECRET-123', 'password' => $password, 'password_confirmation' => $password]);
    $this->postJson('/api/v1/auth/activate', ['token' => 'JETON-ACTIVATION-456', 'password' => $password, 'password_confirmation' => $password]);
    $this->actingAs($user)->postJson('/api/v1/me/password', ['current_password' => $password, 'password' => $password.'x', 'password_confirmation' => $password.'x']);

    $all = implode("\n", $this->logs);
    foreach ([$password, 'mot-de-passe-test-12', 'JETON-SECRET-123', 'JETON-ACTIVATION-456', $user->email, $user->password] as $secret) {
        expect($all)->not->toContain($secret);
    }
});

it('does not log secrets nor request payloads when a request fails with a server error', function () {
    config(['app.debug' => false]);
    Route::middleware('api')->post('/api/v1/__boom-log', fn () => throw new RuntimeException('échec interne'));

    $this->postJson('/api/v1/__boom-log', ['password' => 'Mot-de-passe-Secret-99', 'token' => 'JETON-SECRET-123'])->assertStatus(500);

    $all = implode("\n", $this->logs);
    expect($all)->not->toContain('Mot-de-passe-Secret-99')->not->toContain('JETON-SECRET-123');
});
