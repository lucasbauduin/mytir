<?php

namespace App\Jobs;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

/** Idempotent : ne rien envoyer si le jeton n'existe plus (utilisé ou remplacé). Charge utile chiffrée. */
class SendPasswordResetEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(private readonly int $userId, private readonly string $token)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $user = User::find($this->userId);

        if ($user === null || ! $user->isActive() || ! Password::broker()->tokenExists($user, $this->token)) {
            return;
        }

        $url = config('account.frontend_url').'/reinitialisation?token='.$this->token.'&email='.urlencode($user->email);
        $minutes = (int) config('auth.passwords.users.expire');

        Mail::to($user->email)->send(new PasswordResetMail($user, $url, $minutes));
    }

    public function failed(): void
    {
        report(new \RuntimeException('Échec d\'envoi de l\'e-mail de réinitialisation (utilisateur '.$this->userId.').'));
    }
}
