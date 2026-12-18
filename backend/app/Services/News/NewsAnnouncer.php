<?php

namespace App\Services\News;

use App\Enums\EmailType;
use App\Enums\UserStatus;
use App\Models\News;
use App\Models\User;
use App\Services\Mail\EmailOutbox;
use App\Services\Notification\InternalNotifier;

/**
 * Annonce d'une actualité à tous les comptes actifs : une notification interne et un e-mail par destinataire.
 * À appeler dans la transaction de première publication, avec la ligne `news` verrouillée.
 */
class NewsAnnouncer
{
    public const NOTIFICATION_TYPE = 'NEWS_PUBLISHED';

    public function __construct(private readonly InternalNotifier $notifier, private readonly EmailOutbox $outbox) {}

    public function announce(News $news): int
    {
        $count = 0;

        User::query()->where('status', UserStatus::Active)->chunkById(200, function ($users) use ($news, &$count) {
            foreach ($users as $user) {
                $this->notifier->notify($user, self::NOTIFICATION_TYPE, 'Nouvelle actualité', $news->title, '/actualites/'.$news->uuid);
                $this->outbox->enqueue(EmailType::NewsAnnouncement, $user->email, $user, ['news_id' => $news->id, 'user_id' => $user->id], ['news_id' => $news->id]);
                $count++;
            }
        });

        return $count;
    }
}
