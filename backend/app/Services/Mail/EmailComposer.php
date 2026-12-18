<?php

namespace App\Services\Mail;

use App\Enums\EmailType;
use App\Enums\NewsStatus;
use App\Enums\UserStatus;
use App\Mail\BusinessNotificationMail;
use App\Mail\EmailChangedNoticeMail;
use App\Mail\EmailChangeMail;
use App\Mail\InvitationMail;
use App\Mail\NewsAnnouncementMail;
use App\Mail\PasswordResetMail;
use App\Models\EmailChangeRequest;
use App\Models\EmailLog;
use App\Models\News;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Notification\BusinessMessages;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Password;

/**
 * Construit le modèle prédéfini d'un e-mail à partir de sa charge utile.
 * Retourne null si la demande n'est plus valable (jeton utilisé, expiré, remplacé, compte inéligible).
 */
class EmailComposer
{
    /** @param  array<string, mixed>  $payload */
    public function compose(EmailLog $log, array $payload): ?Mailable
    {
        return match ($log->type) {
            EmailType::Invitation => $this->invitation($payload),
            EmailType::PasswordReset => $this->passwordReset($payload),
            EmailType::EmailChangeConfirmation => $this->emailChange($payload),
            EmailType::EmailChangedNotice => $this->emailChangedNotice($payload),
            EmailType::NewsAnnouncement => $this->newsAnnouncement($payload),
            default => $this->business($log->type, $payload),
        };
    }

    /** @param  array<string, mixed>  $payload */
    private function invitation(array $payload): ?Mailable
    {
        $invitation = UserInvitation::with('user')->find($payload['invitation_id'] ?? 0);

        if ($invitation === null || ! $invitation->isUsable() || $invitation->user->status !== UserStatus::Invited) {
            return null;
        }

        $url = config('account.frontend_url').'/activation?token='.$payload['token'];

        return new InvitationMail($invitation->user, $url, $invitation->expires_at);
    }

    /** @param  array<string, mixed>  $payload */
    private function passwordReset(array $payload): ?Mailable
    {
        $user = User::find($payload['user_id'] ?? 0);

        if ($user === null || ! $user->isActive() || ! Password::broker()->tokenExists($user, $payload['token'])) {
            return null;
        }

        $url = config('account.frontend_url').'/reinitialisation?token='.$payload['token'].'&email='.urlencode($user->email);

        return new PasswordResetMail($user, $url, (int) config('auth.passwords.users.expire'));
    }

    /** @param  array<string, mixed>  $payload */
    private function emailChange(array $payload): ?Mailable
    {
        $request = EmailChangeRequest::with('user')->find($payload['request_id'] ?? 0);

        if ($request === null || ! $request->isUsable() || ! $request->user->isActive()) {
            return null;
        }

        $url = config('account.frontend_url').'/changement-email?token='.$payload['token'];

        return new EmailChangeMail($request->user, $url, $request->expires_at);
    }

    /** @param  array<string, mixed>  $payload */
    private function emailChangedNotice(array $payload): ?Mailable
    {
        $user = User::find($payload['user_id'] ?? 0);

        return $user === null ? null : new EmailChangedNoticeMail($user, (string) $payload['new_email']);
    }

    /** @param  array<string, mixed>  $payload */
    private function business(EmailType $type, array $payload): ?Mailable
    {
        $user = User::find($payload['user_id'] ?? 0);
        if ($user === null || ! $user->isActive()) {
            return null;
        }
        $message = app(BusinessMessages::class)->build($type, $user, $payload);

        return $message === null ? null : new BusinessNotificationMail($type, $user, $message, config('account.frontend_url').$message->link);
    }

    /** @param  array<string, mixed>  $payload */
    private function newsAnnouncement(array $payload): ?Mailable
    {
        $user = User::find($payload['user_id'] ?? 0);
        $news = News::find($payload['news_id'] ?? 0);

        if ($user === null || ! $user->isActive() || $news === null || $news->status === NewsStatus::Draft) {
            return null;
        }

        return new NewsAnnouncementMail($user, $news, config('account.frontend_url').'/actualites/'.$news->uuid);
    }
}
