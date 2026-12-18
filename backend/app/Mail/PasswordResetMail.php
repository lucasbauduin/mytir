<?php

namespace App\Mail;

use App\Enums\EmailType;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Modèle prédéfini, non personnalisable ; expéditeur et Reply-To génériques MyTir. */
class PasswordResetMail extends Mailable
{
    public function __construct(public readonly User $user, public readonly string $url, public readonly int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address(config('mail.reply_to.address'), config('mail.reply_to.name'))],
            subject: EmailType::PasswordReset->subject(),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.password-reset');
    }
}
