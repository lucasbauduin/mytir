<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitionDiscipline extends Model
{
    use HasUuids;

    protected $fillable = ['competition_id', 'discipline_id'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Discipline, $this> */
    public function discipline(): BelongsTo
    {
        return $this->belongsTo(Discipline::class);
    }
}
