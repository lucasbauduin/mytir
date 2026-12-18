<?php

namespace App\Models;

use App\Models\Concerns\HasActiveState;
use Database\Factories\ShootingRangeFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ShootingRange extends Model
{
    /** @use HasFactory<ShootingRangeFactory> */
    use HasActiveState, HasFactory, HasUuids;

    public const INACTIVE_CODE = 'SHOOTING_RANGE_INACTIVE';

    public const INACTIVE_MESSAGE = 'Ce stand est inactif.';

    public const EDITABLE = ['name', 'address', 'postal_code', 'city', 'additional_info'];

    protected $fillable = self::EDITABLE;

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
