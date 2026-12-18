<?php

namespace App\Services\Mail;

use App\Enums\EmailType;
use App\Enums\NewsStatus;
use App\Enums\UserStatus;
use App\Exceptions\DomainRuleException;
use App\Models\EmailChangeRequest;
use App\Models\EmailLog;
use App\Models\News;
use App\Models\Registration;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Account\InvitationToken;
use App\Services\Reminder\ReminderEligibility;
use Illuminate\Support\Facades\Password;

/**
 * Prépare la charge utile d'une relance manuelle, dans la transaction appelante.
 * Les jetons à usage unique ne sont pas conservés : un nouveau jeton est émis et l'ancien invalidé.
 */
class EmailRetryPreparer
{
    public const UNAVAILABLE_CODE = 'EMAIL_RETRY_UNAVAILABLE';

    /**
     * @return array<string, mixed>
     *
     * @throws DomainRuleException si la demande d'origine n'est plus applicable
     */
    public function prepare(EmailLog $log, User $actor): array
    {
        $user = $log->user_id === null ? null : User::whereKey($log->user_id)->lockForUpdate()->first();

        if ($user === null) {
            throw $this->unavailable();
        }

        return match ($log->type) {
            EmailType::Invitation => $this->invitation($log, $user, $actor),
            EmailType::PasswordReset => $this->passwordReset($log, $user),
            EmailType::EmailChangeConfirmation => $this->emailChange($log, $user),
            EmailType::EmailChangedNotice => ['user_id' => $user->id, 'new_email' => $user->email],
            EmailType::NewsAnnouncement => $this->newsAnnouncement($log, $user),
            default => $this->business($log, $user),
        };
    }

    /** @return array<string, mixed> */
    private function invitation(EmailLog $log, User $user, User $actor): array
    {
        if ($user->status !== UserStatus::Invited || $user->email !== $log->recipient) {
            throw $this->unavailable();
        }

        UserInvitation::where('user_id', $user->id)->whereNull('accepted_at')
            ->where('expires_at', '>', now())->update(['expires_at' => now()]);

        $token = InvitationToken::generate();
        $invitation = UserInvitation::create([
            'user_id' => $user->id,
            'token_hash' => InvitationToken::hash($token),
            'expires_at' => now()->addHours((int) config('account.invitation_ttl_hours')),
            'created_by' => $actor->id,
        ]);

        return ['invitation_id' => $invitation->id, 'token' => $token];
    }

    /** @return array<string, mixed> */
    private function passwordReset(EmailLog $log, User $user): array
    {
        if (! $user->isActive() || $user->email !== $log->recipient) {
            throw $this->unavailable();
        }

        return ['user_id' => $user->id, 'token' => Password::broker()->createToken($user)];
    }

    /** @return array<string, mixed> */
    private function emailChange(EmailLog $log, User $user): array
    {
        $latest = EmailChangeRequest::where('user_id', $user->id)->latest('id')->first();

        if (! $user->isActive() || $latest === null || $latest->new_email !== $log->recipient
            || $latest->consumed_at !== null || $latest->cancelled_at !== null
            || User::where('email', $latest->new_email)->exists()) {
            throw $this->unavailable();
        }

        $latest->update(['cancelled_at' => now()]);

        $token = InvitationToken::generate();
        $request = EmailChangeRequest::create([
            'user_id' => $user->id,
            'new_email' => $latest->new_email,
            'token_hash' => InvitationToken::hash($token),
            'expires_at' => now()->addHours((int) config('account.email_change_ttl_hours')),
        ]);

        return ['request_id' => $request->id, 'token' => $token];
    }

    /** @return array<string, mixed> */
    private function newsAnnouncement(EmailLog $log, User $user): array
    {
        $news = $log->news_id === null ? null : News::find($log->news_id);

        if ($news === null || $news->status === NewsStatus::Draft || ! $user->isActive() || $user->email !== $log->recipient) {
            throw $this->unavailable();
        }

        return ['news_id' => $news->id, 'user_id' => $user->id];
    }

    /** @return array<string, mixed> */
    private function business(EmailLog $log, User $user): array
    {
        if (! $user->isActive() || $user->email !== $log->recipient) {
            throw $this->unavailable();
        }

        if ($log->type->isReminder()) {
            $registration = $log->registration_id === null ? null : Registration::find($log->registration_id);
            if ($registration === null || ! app(ReminderEligibility::class)->isEligible($registration)) {
                throw $this->unavailable();
            }
        }

        return [
            'user_id' => $user->id,
            'registration_id' => $log->registration_id,
            'competition_id' => $log->competition_id,
            'subject_user_id' => $log->subject_user_id,
            'cancelled_count' => $log->cancelled_count,
        ];
    }

    private function unavailable(): DomainRuleException
    {
        return new DomainRuleException('Cet e-mail ne peut plus être relancé : la demande d\'origine n\'est plus applicable.', self::UNAVAILABLE_CODE);
    }
}
