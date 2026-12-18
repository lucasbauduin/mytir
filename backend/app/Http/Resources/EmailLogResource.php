<?php

namespace App\Http\Resources;

use App\Models\EmailLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EmailLog */
class EmailLogResource extends JsonResource
{
    public static $wrap = 'data';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'recipient' => $this->recipient,
            'subject' => $this->subject,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'error_message' => $this->error_message,
            'attempt_count' => $this->attempt_count,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'attempts' => $this->whenLoaded('attempts', fn () => $this->attempts->map(fn ($a) => [
                'status' => $a->status,
                'failure_reason' => $a->failure_reason,
                'attempted_at' => $a->attempted_at->toIso8601String(),
            ])->all()),
        ];
    }
}
