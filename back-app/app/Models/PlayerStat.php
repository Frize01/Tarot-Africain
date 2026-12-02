<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Compteurs d'un joueur pour un jeu (cf. App\Game\Support\PlayerStats). */
class PlayerStat extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'game_id', 'played', 'wins', 'current_streak', 'best_streak', 'counters', 'last_played_at'];

    protected $casts = [
        'played'         => 'integer',
        'wins'           => 'integer',
        'current_streak' => 'integer',
        'best_streak'    => 'integer',
        'counters'       => 'array',
        'last_played_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Cumul propre au jeu (0 s'il n'existe pas encore). */
    public function counter(string $key): int
    {
        return (int) ($this->counters[$key] ?? 0);
    }
}
