<?php

namespace App\Models;

use App\Models\Concerns\HasActiveState;
use Database\Factories\DisciplineFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Discipline extends Model
{
    /** @use HasFactory<DisciplineFactory> */
    use HasActiveState, HasFactory, HasUuids;

    public const INACTIVE_CODE = 'DISCIPLINE_INACTIVE';

    public const INACTIVE_MESSAGE = 'Cette discipline est inactive.';

    protected $fillable = ['name', 'description'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
