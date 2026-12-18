<?php

namespace App\Services\News;

use App\Enums\NewsStatus;
use App\Exceptions\DomainRuleException;
use App\Models\News;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie d'une actualité (REGLES_METIER §9). L'annonce n'est émise qu'à la première publication
 * (`announced_at` NULL) ; dépublier, archiver, republier ou corriger ne renvoient jamais d'annonce.
 */
class NewsLifecycle
{
    public function __construct(private readonly NewsAnnouncer $announcer, private readonly AuditTrail $audit) {}

    /** @throws DomainRuleException */
    public function publish(User $actor, News $target): News
    {
        return DB::transaction(function () use ($actor, $target) {
            $news = $this->lock($target);
            $this->assertStatus($news, NewsStatus::Draft, 'Seule une actualité en brouillon peut être publiée.');

            $first = $news->announced_at === null;
            $news->status = NewsStatus::Published;

            if ($first) {
                $news->published_at = now();
                $news->announced_at = now();
            }

            $news->save();
            $recipients = $first ? $this->announcer->announce($news) : 0;

            $this->audit->record(
                $actor, 'NEWS_PUBLISHED', 'news', $news->uuid,
                $first ? 'Première publication d\'une actualité.' : 'Nouvelle publication d\'une actualité (sans annonce).',
                ['status' => NewsStatus::Draft->value], ['status' => NewsStatus::Published->value, 'announced_recipients' => $recipients],
            );

            return $news;
        });
    }

    /** @throws DomainRuleException */
    public function unpublish(User $actor, News $target): News
    {
        return $this->move($actor, $target, NewsStatus::Published, NewsStatus::Draft, 'NEWS_UNPUBLISHED', 'Dépublication d\'une actualité.', 'Seule une actualité publiée peut être dépubliée.');
    }

    /** @throws DomainRuleException */
    public function archive(User $actor, News $target): News
    {
        return $this->move($actor, $target, NewsStatus::Published, NewsStatus::Archived, 'NEWS_ARCHIVED', 'Archivage d\'une actualité.', 'Seule une actualité publiée peut être archivée.');
    }

    /** @throws DomainRuleException */
    public function republish(User $actor, News $target): News
    {
        return $this->move($actor, $target, NewsStatus::Archived, NewsStatus::Published, 'NEWS_REPUBLISHED', 'Republication d\'une actualité archivée (sans annonce).', 'Seule une actualité archivée peut être republiée.');
    }

    /** @throws DomainRuleException */
    public function delete(User $actor, News $target): void
    {
        DB::transaction(function () use ($actor, $target) {
            $news = $this->lock($target);

            if ($news->status !== NewsStatus::Draft || $news->announced_at !== null) {
                throw new DomainRuleException('Seul un brouillon jamais publié peut être supprimé.', 'NEWS_DELETE_NOT_ALLOWED');
            }

            $snapshot = ['title' => $news->title, 'status' => $news->status->value];
            $news->delete();
            $this->audit->record($actor, 'NEWS_DELETED', 'news', $news->uuid, 'Suppression d\'une actualité en brouillon.', $snapshot, null);
        });
    }

    private function move(User $actor, News $target, NewsStatus $from, NewsStatus $to, string $action, string $description, string $error): News
    {
        return DB::transaction(function () use ($actor, $target, $from, $to, $action, $description, $error) {
            $news = $this->lock($target);
            $this->assertStatus($news, $from, $error);

            $news->status = $to;
            $news->save();
            $this->audit->record($actor, $action, 'news', $news->uuid, $description, ['status' => $from->value], ['status' => $to->value]);

            return $news;
        });
    }

    private function assertStatus(News $news, NewsStatus $expected, string $message): void
    {
        if ($news->status !== $expected) {
            throw new DomainRuleException($message, 'NEWS_TRANSITION_NOT_ALLOWED');
        }
    }

    private function lock(News $news): News
    {
        return News::query()->whereKey($news->id)->lockForUpdate()->firstOrFail();
    }
}
