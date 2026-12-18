<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Paramètres du club : une seule ligne (id = 1), jamais créée ni supprimée par l'API. */
class ClubSetting extends Model
{
    public const SINGLETON_ID = 1;

    public const DEFAULT_NAME = 'Club de tir';

    public const EDITABLE = ['club_name', 'address', 'postal_code', 'city', 'contact_email', 'phone'];

    protected $fillable = self::EDITABLE;

    public $incrementing = false;

    public static function instance(): self
    {
        DB::table('club_settings')->insertOrIgnore([
            'id' => self::SINGLETON_ID,
            'club_name' => self::DEFAULT_NAME,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return self::query()->findOrFail(self::SINGLETON_ID);
    }
}
