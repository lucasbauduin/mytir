<?php

namespace App\Http\Resources;

use App\Enums\NewsStatus;
use App\Models\News;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin News */
class NewsResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $manager = $request->user()?->isSportsManagement() ?? false;

        return [
            'id' => $this->uuid,
            'title' => $this->title,
            'content' => $this->content,
            'status' => $this->status->value,
            'published_at' => $this->published_at?->toIso8601String(),
            $this->mergeWhen($manager, fn () => [
                'created_by' => $this->creator->uuid,
                'created_at' => $this->created_at->toIso8601String(),
                'updated_at' => $this->updated_at->toIso8601String(),
                'can_publish' => $this->status === NewsStatus::Draft,
                'can_unpublish' => $this->status === NewsStatus::Published,
                'can_archive' => $this->status === NewsStatus::Published,
                'can_republish' => $this->status === NewsStatus::Archived,
                'can_delete' => $this->status === NewsStatus::Draft && ! $this->hasBeenPublished(),
            ]),
        ];
    }
}
