<?php

namespace App\Services\Auth;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/** Limitation progressive par compte (e-mail normalisé) et par adresse IP. */
class LoginThrottle
{
    private Repository $cache;

    public function __construct()
    {
        $this->cache = Cache::store();
    }

    /** Secondes d'attente restantes (0 si la tentative est autorisée). */
    public function retryAfter(string $email, string $ip): int
    {
        return max(
            $this->remaining($this->accountKey($email)),
            $this->remaining($this->ipKey($ip)),
        );
    }

    public function recordFailure(string $email, string $ip): void
    {
        $this->hit($this->accountKey($email), config('auth_throttle.account'));
        $this->hit($this->ipKey($ip), config('auth_throttle.ip'));
    }

    /** Un succès réinitialise le compteur du compte, pas celui de l'IP. */
    public function clearAccount(string $email): void
    {
        $this->cache->forget($this->accountKey($email));
    }

    /** @param array{threshold: int, delays: list<int>} $rule */
    private function hit(string $key, array $rule): void
    {
        $state = $this->cache->get($key, ['count' => 0, 'until' => 0]);
        $count = $state['count'] + 1;
        $until = 0;

        if ($count >= $rule['threshold']) {
            $step = min($count - $rule['threshold'], count($rule['delays']) - 1);
            $until = now()->timestamp + $rule['delays'][$step];
        }

        $this->cache->put($key, ['count' => $count, 'until' => $until], config('auth_throttle.decay_seconds'));
    }

    private function remaining(string $key): int
    {
        $state = $this->cache->get($key);

        return $state === null ? 0 : max(0, $state['until'] - now()->timestamp);
    }

    private function accountKey(string $email): string
    {
        return 'login-throttle:account:'.sha1(mb_strtolower(trim($email)));
    }

    private function ipKey(string $ip): string
    {
        return 'login-throttle:ip:'.sha1($ip);
    }
}
