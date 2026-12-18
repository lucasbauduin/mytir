<?php

namespace App\Mail;

use App\Enums\EmailType;
use App\Models\News;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Annonce d'une nouvelle actualité : titre et lien uniquement, le contenu reste dans l'application. */
class NewsAnnouncementMail extends Mailable
{
    public function __construct(public readonly User $user, public readonly News $news, public readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address(config('mail.reply_to.address'), config('mail.reply_to.name'))],
            subject: EmailType::NewsAnnouncement->subject(),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.news-announcement');
    }
}
