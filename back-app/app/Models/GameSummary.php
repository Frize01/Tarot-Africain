<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bilan de fin de partie (cf. App\Game\Support\GameSummaries) ; `data` est propre à chaque jeu. */
class GameSummary extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['room_id', 'game_id', 'data'];

    protected $casts = ['data' => 'array'];
}
