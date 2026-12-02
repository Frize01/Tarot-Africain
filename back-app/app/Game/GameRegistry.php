<?php

namespace App\Game;

use App\Game\Contracts\GameEngine;
use App\Models\Room;
use Illuminate\Contracts\Container\Container;

/**
 * Trouve le moteur d'un jeu à partir de son slug (games.slug), d'après config/games.php.
 * Ajouter un jeu : créer son moteur (app/Games/<Jeu>/) et l'ajouter à config('games.engines').
 */
class GameRegistry
{
    public function __construct(private readonly Container $app) {}

    public function has(string $slug): bool
    {
        return config("games.engines.{$slug}") !== null;
    }

    public function engine(string $slug): GameEngine
    {
        $class = config("games.engines.{$slug}");
        abort_if($class === null, 404, "Jeu inconnu : {$slug}.");

        return $this->app->make($class);
    }

    public function forRoom(Room $room): GameEngine
    {
        $room->loadMissing('game');

        return $this->engine($room->game->slug);
    }

    /** null si la room n'existe plus (supprimée entre-temps) ou si son jeu n'a pas de moteur. */
    public function forRoomId(string $roomId): ?GameEngine
    {
        $room = Room::with('game')->find($roomId);

        return $room && $this->has($room->game->slug) ? $this->forRoom($room) : null;
    }
}
