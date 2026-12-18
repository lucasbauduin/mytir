<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Enums\RegistrationStatus;
use Database\Factories\RegistrationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Registration extends Model
{
    /** @use HasFactory<RegistrationFactory> */
    use HasFactory, HasUuids;

    // L'annulation (auteur, date, motif, commentaire) est posée par RegistrationCancellation.
    protected $fillable = ['user_id', 'series_id', 'status', 'attendance_status'];

    protected function casts(): array
    {
        return [
            'status' => RegistrationStatus::class,
            'attendance_status' => AttendanceStatus::class,
            'cancelled_at' => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Series, $this> */
    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class);
    }

    /** @return HasOne<Result, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(Result::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasOne<self, $this> */
    public function replacedBy(): HasOne
    {
        return $this->hasOne(self::class, 'previous_registration_id');
    }

    /** @return BelongsTo<self, $this> */
    public function previousRegistration(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_registration_id');
    }
}
