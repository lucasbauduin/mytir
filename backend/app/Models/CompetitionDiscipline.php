<?php

namespace App\Models;

use Database\Factories\CompetitionDisciplineFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitionDiscipline extends Model
{
    /** @use HasFactory<CompetitionDisciplineFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['competition_id', 'discipline_id'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Competition, $this> */
    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    /** @return BelongsTo<Discipline, $this> */
    public function discipline(): BelongsTo
    {
        return $this->belongsTo(Discipline::class);
    }
}
