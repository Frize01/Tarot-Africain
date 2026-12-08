<?php

namespace App\Http\Controllers;

use App\Cosmetics\AvatarLook;
use Illuminate\Http\Request;

/** Apparence du personnage 3D du joueur connecté (compte ou invité). */
class LookController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate(['look' => ['required', 'array'], ...AvatarLook::rules('look.')]);

        $user = $request->user();
        $user->look = AvatarLook::normalize($data['look']);
        $user->save();

        return response()->json(['look' => $user->look]);
    }
}
