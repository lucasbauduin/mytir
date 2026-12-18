<?php

namespace App\Enums;

enum EmailType: string
{
    case Invitation = 'INVITATION';
    case PasswordReset = 'PASSWORD_RESET';
    case EmailChangeConfirmation = 'EMAIL_CHANGE_CONFIRMATION';
    case EmailChangedNotice = 'EMAIL_CHANGED_NOTICE';
    case NewsAnnouncement = 'NEWS_ANNOUNCEMENT';

    /** Sujet du modèle prédéfini (non personnalisable). */
    public function subject(): string
    {
        return match ($this) {
            self::Invitation => 'Invitation à rejoindre MyTir',
            self::PasswordReset => 'Réinitialisation de votre mot de passe MyTir',
            self::EmailChangeConfirmation => 'Validez votre nouvelle adresse e-mail MyTir',
            self::EmailChangedNotice => 'L\'adresse e-mail de votre compte MyTir a changé',
            self::NewsAnnouncement => 'Nouvelle actualité MyTir',
        };
    }
}
