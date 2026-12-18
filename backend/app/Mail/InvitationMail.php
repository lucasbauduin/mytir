<?php

namespace App\Mail;

use App\Enums\EmailType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Modèle prédéfini, non personnalisable ; expéditeur et Reply-To génériques MyTir. */
class InvitationMail extends Mailable
{
    public function __construct(public readonly User $user, public readonly string $url, public readonly CarbonInterface $expiresAt) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address(config('mail.reply_to.address'), config('mail.reply_to.name'))],
            subject: EmailType::Invitation->subject(),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.invitation');
    }
}
