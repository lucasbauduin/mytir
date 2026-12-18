<?php

namespace App\Models;

use App\Enums\EmailStatus;
use App\Enums\EmailType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un e-mail sortant ; `status` et `attempt_count` sont dérivés des lignes `email_attempts`. */
class EmailLog extends Model
{
    use HasUuids;

    protected $hidden = ['id'];

    protected $fillable = ['user_id', 'news_id', 'registration_id', 'competition_id', 'subject_user_id', 'cancelled_count', 'recipient', 'subject', 'type', 'status', 'error_message', 'attempt_count', 'sent_at'];

    protected function casts(): array
    {
        return ['type' => EmailType::class, 'status' => EmailStatus::class, 'sent_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return HasMany<EmailAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(EmailAttempt::class)->orderBy('attempted_at')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
