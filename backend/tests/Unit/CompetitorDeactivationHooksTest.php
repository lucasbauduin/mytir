<?php

use App\Contracts\CompetitorDeactivationHandler;
use App\Models\User;
use App\Services\CompetitorDeactivationHooks;

it('runs tagged handlers and is a no-op without any', function () {
    $user = new User;
    app(CompetitorDeactivationHooks::class)->run($user, $user);

    $handler = new class implements CompetitorDeactivationHandler
    {
        public ?User $received = null;

        public function handle(User $competitor, User $actor): void
        {
            $this->received = $competitor;
        }
    };
    app()->instance('test.handler', $handler);
    app()->tag('test.handler', CompetitorDeactivationHooks::TAG);

    app(CompetitorDeactivationHooks::class)->run($user, $user);
    expect($handler->received)->toBe($user);
});
