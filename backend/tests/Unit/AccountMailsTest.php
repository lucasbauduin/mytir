<?php

use App\Mail\InvitationMail;
use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders the predefined French invitation and reset emails with their link', function () {
    $user = new User(['first_name' => 'Alice', 'email' => 'alice@example.test']);

    $invitation = (new InvitationMail($user, 'http://front.test/activation?token=abc', now()->addDays(7)))->render();
    $reset = (new PasswordResetMail($user, 'http://front.test/reinitialisation?token=abc', 60))->render();

    expect($invitation)->toContain('Bonjour Alice', 'Activer mon compte', 'http://front.test/activation?token=abc')
        ->and($reset)->toContain('Bonjour Alice', 'expire dans 60 minutes', 'http://front.test/reinitialisation?token=abc');
});
