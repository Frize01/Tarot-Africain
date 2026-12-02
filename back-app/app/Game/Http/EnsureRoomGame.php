<?php

namespace App\Game\Http;

use App\Models\Room;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes d'un jeu (`room.game:<slug>`) : la room de l'URL doit être une partie de ce jeu
 * (pas d'annonce de Tarot envoyée à une partie d'un autre jeu), et l'utilisateur doit en faire partie.
 */
class EnsureRoomGame
{
    public function handle(Request $request, Closure $next, string $slug): Response
    {
        $room = $request->route('room');
        if ($room instanceof Room) {
            $room->loadMissing('game');
            abort_if($room->game?->slug !== $slug, 404, "Cette partie n'est pas une partie de ce jeu.");
            abort_unless(
                $room->players()->where('user_id', $request->user()?->id)->exists(),
                403,
                "Vous ne faites pas partie de cette partie."
            );
        }

        return $next($request);
    }
}
