<?php

namespace App\Models;

use App\Enums\NewsStatus;
use Database\Factories\NewsFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** `announced_at` est renseigné à la première publication : l'annonce n'est jamais renvoyée ensuite. */
class News extends Model
{
    /** @use HasFactory<NewsFactory> */
    use HasFactory, HasUuids;

    protected $table = 'news';

    protected $fillable = ['title', 'content'];

    protected function casts(): array
    {
        return [
            'status' => NewsStatus::class,
            'published_at' => 'datetime',
            'announced_at' => 'datetime',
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isVisibleToCompetitors(): bool
    {
        return $this->status === NewsStatus::Published;
    }

    public function hasBeenPublished(): bool
    {
        return $this->announced_at !== null;
    }
}
