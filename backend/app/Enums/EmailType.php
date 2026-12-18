<?php

namespace App\Enums;

enum EmailType: string
{
    case Invitation = 'INVITATION';
    case PasswordReset = 'PASSWORD_RESET';
    case EmailChangeConfirmation = 'EMAIL_CHANGE_CONFIRMATION';
    case EmailChangedNotice = 'EMAIL_CHANGED_NOTICE';
    case NewsAnnouncement = 'NEWS_ANNOUNCEMENT';
    case RegistrationCreatedByManagement = 'REGISTRATION_CREATED_BY_MANAGEMENT';
    case RegistrationCancelledByCompetitor = 'REGISTRATION_CANCELLED_BY_COMPETITOR';
    case RegistrationCancelledByManagement = 'REGISTRATION_CANCELLED_BY_MANAGEMENT';
    case RegistrationSeriesChanged = 'REGISTRATION_SERIES_CHANGED';
    case SeriesCancelled = 'SERIES_CANCELLED';
    case CompetitionCancelled = 'COMPETITION_CANCELLED';
    case CompetitorDeactivated = 'COMPETITOR_DEACTIVATED';
    case Reminder7Days = 'REMINDER_7_DAYS';
    case Reminder48Hours = 'REMINDER_48_HOURS';
    case ReminderEveningBefore = 'REMINDER_EVENING_BEFORE';

    /** Types métier (lots C et D) : un message construit à partir des références du journal. */
    public function isBusiness(): bool
    {
        return match ($this) {
            self::Invitation, self::PasswordReset, self::EmailChangeConfirmation, self::EmailChangedNotice, self::NewsAnnouncement => false,
            default => true,
        };
    }

    public function isReminder(): bool
    {
        return in_array($this, [self::Reminder7Days, self::Reminder48Hours, self::ReminderEveningBefore], true);
    }

    /** Sujet du modèle prédéfini (non personnalisable). */
    public function subject(): string
    {
        return match ($this) {
            self::Invitation => 'Invitation à rejoindre MyTir',
            self::PasswordReset => 'Réinitialisation de votre mot de passe MyTir',
            self::EmailChangeConfirmation => 'Validez votre nouvelle adresse e-mail MyTir',
            self::EmailChangedNotice => 'L\'adresse e-mail de votre compte MyTir a changé',
            self::NewsAnnouncement => 'Nouvelle actualité MyTir',
            self::RegistrationCreatedByManagement => 'Vous avez été inscrit(e) à une série',
            self::RegistrationCancelledByCompetitor => 'Un compétiteur a annulé son inscription',
            self::RegistrationCancelledByManagement => 'Votre inscription a été annulée',
            self::RegistrationSeriesChanged => 'Votre inscription a changé de série',
            self::SeriesCancelled => 'Une série a été annulée',
            self::CompetitionCancelled => 'Une compétition a été annulée',
            self::CompetitorDeactivated => 'Un compétiteur a été désactivé',
            self::Reminder7Days => 'Rappel : votre série a lieu dans 7 jours',
            self::Reminder48Hours => 'Rappel : votre série a lieu dans 48 heures',
            self::ReminderEveningBefore => 'Rappel : votre série a lieu demain',
        };
    }
}
