<?php

namespace App\Http\Controllers;

use App\Cosmetics\{AvatarLook, PlayerCosmetics};
use App\Shop\Showcase;
use Illuminate\Http\Request;

/** Apparence du personnage 3D et éléments de personnalisation du joueur. */
class LookController extends Controller
{
    /** Catalogue pour le miroir et la boutique, avec ce qui est verrouillé pour ce joueur, et la vitrine (route publique). */
    public function cosmetics(Request $request, PlayerCosmetics $player, Showcase $showcase)
    {
        return response()->json(['items' => $player->forPlayer($request->user('sanctum')), 'shop' => $showcase->current()]);
    }

    public function update(Request $request, AvatarLook $looks)
    {
        $request->validate(['look' => ['required', 'array']]);

        $user       = $request->user();
        $user->look = $looks->validateFor($user, $request->input('look'));
        $user->save();

        return response()->json(['look' => $user->look]);
    }
}
