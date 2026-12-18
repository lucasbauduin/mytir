<?php

namespace App\Models;

use App\Enums\CompetitionStatus;
use Database\Factories\CompetitionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Competition extends Model
{
    /** @use HasFactory<CompetitionFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['name', 'description', 'start_date', 'end_date'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => CompetitionStatus::class,
            'archived_at' => 'datetime',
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

    /** @return BelongsTo<SportSeason, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(SportSeason::class, 'sport_season_id');
    }

    /** @return BelongsTo<ShootingRange, $this> */
    public function shootingRange(): BelongsTo
    {
        return $this->belongsTo(ShootingRange::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CompetitionDiscipline, $this> */
    public function competitionDisciplines(): HasMany
    {
        return $this->hasMany(CompetitionDiscipline::class);
    }

    /** @return BelongsToMany<Discipline, $this> */
    public function disciplines(): BelongsToMany
    {
        return $this->belongsToMany(Discipline::class, 'competition_disciplines')->orderBy('disciplines.name')->orderBy('disciplines.id');
    }

    /** Un compétiteur ne voit ni brouillon ni compétition archivée (une annulée reste visible). */
    public function scopeVisibleToCompetitors(Builder $query): Builder
    {
        return $query->where('status', '!=', CompetitionStatus::Draft->value)->whereNull('archived_at');
    }

    public function isVisibleToCompetitors(): bool
    {
        return $this->status !== CompetitionStatus::Draft && $this->archived_at === null;
    }
}
