<?php

namespace App\Models;

use Database\Factories\SeriesFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Series extends Model
{
    /** @use HasFactory<SeriesFactory> */
    use HasFactory, HasUuids;

    protected $table = 'series';

    protected $fillable = ['competition_discipline_id', 'date', 'start_time', 'end_time', 'capacity'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'capacity' => 'integer',
            'is_cancelled' => 'boolean',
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

    /** @return BelongsTo<CompetitionDiscipline, $this> */
    public function competitionDiscipline(): BelongsTo
    {
        return $this->belongsTo(CompetitionDiscipline::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Heure au format HH:MM (la colonne TIME renvoie HH:MM:SS). */
    public function startTime(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    public function endTime(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }
}
