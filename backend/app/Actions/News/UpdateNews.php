<?php

namespace App\Actions\News;

use App\Models\News;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

/** Une correction ne change jamais le statut et ne déclenche aucune annonce. */
class UpdateNews
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param  array{title?: string, content?: string}  $data */
    public function __invoke(User $actor, News $target, array $data): News
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $news = News::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $old = ['title' => $news->title, 'content' => $news->content];

            $news->fill($data);

            if ($news->isDirty()) {
                $news->save();
                $this->audit->record($actor, 'NEWS_UPDATED', 'news', $news->uuid, 'Modification d\'une actualité.', $old, [
                    'title' => $news->title,
                    'content' => $news->content,
                ]);
            }

            return $news;
        });
    }
}
