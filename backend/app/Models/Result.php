<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Résultat courant d'une inscription (REGLES_METIER §8.2) ; l'historique des corrections est dans le journal d'audit. */
class Result extends Model
{
    use HasUuids;

    protected $fillable = ['registration_id', 'score', 'created_by'];

    protected function casts(): array
    {
        return ['score' => 'decimal:2'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Registration, $this> */
    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
