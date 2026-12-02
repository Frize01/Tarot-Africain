<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Résultat d'un joueur à la fin d'une partie (cf. App\Game\Support\GameResults). */
class GameResult extends Model
{
    public $timestamps = false;

    protected $fillable = ['room_id', 'game_id', 'user_id', 'rank', 'players', 'is_winner', 'score', 'finished_at'];

    protected $casts = [
        'rank'        => 'integer',
        'players'     => 'integer',
        'is_winner'   => 'boolean',
        'score'       => 'integer',
        'finished_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }
}
