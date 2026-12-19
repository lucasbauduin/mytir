<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

function probeForwardedRequest(): array
{
    Route::get('/api/v1/_probe-proxy', fn (Request $request) => [
        'ip' => $request->ip(),
        'secure' => $request->isSecure(),
    ]);

    return test()->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
        ->getJson('/api/v1/_probe-proxy')->json();
}

afterEach(function () {
    putenv('TRUSTED_PROXIES');
    unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
});

it('ignores forwarded headers when no proxy is trusted', function () {
    $this->refreshApplication();

    expect(probeForwardedRequest())->toBe(['ip' => '10.0.0.5', 'secure' => false]);
});

it('honours forwarded headers only from a trusted proxy', function () {
    putenv('TRUSTED_PROXIES=10.0.0.0/8');
    $this->refreshApplication();

    expect(probeForwardedRequest())->toBe(['ip' => '203.0.113.7', 'secure' => true]);
});

it('does not trust forwarded headers from an untrusted source', function () {
    putenv('TRUSTED_PROXIES=192.168.1.1');
    $this->refreshApplication();

    expect(probeForwardedRequest())->toBe(['ip' => '10.0.0.5', 'secure' => false]);
});
