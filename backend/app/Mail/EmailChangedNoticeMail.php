<?php

namespace App\Mail;

use App\Enums\EmailType;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Information envoyée à l'ancienne adresse après validation du changement. */
class EmailChangedNoticeMail extends Mailable
{
    public function __construct(public readonly User $user, public readonly string $newEmail) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address(config('mail.reply_to.address'), config('mail.reply_to.name'))],
            subject: EmailType::EmailChangedNotice->subject(),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.email-changed-notice');
    }
}
