<?php

namespace App\Actions\News;

use App\Enums\NewsStatus;
use App\Models\News;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

class CreateNews
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param  array{title: string, content: string}  $data */
    public function __invoke(User $actor, array $data): News
    {
        return DB::transaction(function () use ($actor, $data) {
            $news = new News($data);
            $news->forceFill(['status' => NewsStatus::Draft, 'created_by' => $actor->id])->save();

            $this->audit->record($actor, 'NEWS_CREATED', 'news', $news->uuid, 'Création d\'une actualité.', null, [
                'title' => $news->title,
                'status' => $news->status->value,
            ]);

            return $news;
        });
    }
}
