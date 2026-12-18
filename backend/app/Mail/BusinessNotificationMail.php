<?php

namespace App\Mail;

use App\Enums\EmailType;
use App\Models\User;
use App\Services\Notification\BusinessMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Modèle prédéfini des e-mails métier du lot C (inscriptions, annulations, désactivation) : texte, bouton et signature. */
class BusinessNotificationMail extends Mailable
{
    public function __construct(public readonly EmailType $type, public readonly User $user, public readonly BusinessMessage $message, public readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address(config('mail.reply_to.address'), config('mail.reply_to.name'))],
            subject: $this->type->subject(),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.business-notification', with: [
            'body' => $this->message->body,
            'buttonLabel' => $this->message->buttonLabel,
        ]);
    }
}
