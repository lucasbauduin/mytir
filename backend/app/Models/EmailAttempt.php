<?php

namespace App\Models;

use App\Exceptions\ImmutableRecordException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une tentative d'envoi ; jamais modifiée ni supprimée. */
class EmailAttempt extends Model
{
    protected $hidden = ['id', 'email_log_id'];

    protected $fillable = ['email_log_id', 'status', 'failure_reason', 'attempted_at'];

    protected function casts(): array
    {
        return ['attempted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ImmutableRecordException('Une tentative d\'envoi ne peut pas être modifiée.'));
        static::deleting(fn () => throw new ImmutableRecordException('Une tentative d\'envoi ne peut pas être supprimée.'));
    }

    /** @return BelongsTo<EmailLog, $this> */
    public function emailLog(): BelongsTo
    {
        return $this->belongsTo(EmailLog::class);
    }
}
