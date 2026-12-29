<?php

namespace App\Http\Controllers;

use App\Shop\{Shop, ShopException};
use Illuminate\Http\Request;

/** Boutique : achat d'un élément de personnalisation (le catalogue et la vitrine : GET /api/cosmetics). */
class ShopController extends Controller
{
    public function buy(Request $request, Shop $shop)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:64']]);
        $user = $request->user();

        try {
            $purchase = $shop->buy($user, $data['code']);
        } catch (ShopException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['code' => $data['code'], 'price' => $purchase->price, 'gold' => (int) $user->fresh()->gold]);
    }
}
