<?php

namespace App\Shop;

use App\Cosmetics\{CosmeticCatalog, PlayerCosmetics};
use App\Gold\{GoldWallet, InsufficientGold};
use App\Models\{Cosmetic, CosmeticPurchase, GoldTransaction, User};
use Illuminate\Support\Facades\DB;

/**
 * Achats à la boutique. Règles (validées) :
 *  - réservée aux comptes inscrits (un invité garde ses pièces, mais n'achète pas) ;
 *  - seulement un élément en vente (prix fixé dans l'administration), au prix du moment ;
 *  - pas deux fois le même élément, ni un élément qu'on a déjà (par un succès) ;
 *  - jamais remboursé.
 * La dépense et l'achat s'écrivent dans la même transaction, la ligne du joueur verrouillée : deux
 * clics rapprochés ne paient pas deux fois.
 */
class Shop
{
    public function __construct(
        private readonly CosmeticCatalog $catalog,
        private readonly PlayerCosmetics $player,
        private readonly GoldWallet $wallet,
    ) {}

    public function buy(User $user, string $code): CosmeticPurchase
    {
        if ($user->is_guest) {
            throw new ShopException('Crée un compte pour acheter à la boutique : tes pièces te suivront.');
        }
        $this->catalog->ensureSynced();
        $cosmetic = Cosmetic::where('code', $code)->first();
        if (!$cosmetic || !$this->catalog->get($code) || $cosmetic->price === null) {
            throw new ShopException('Cet article n\'est pas en vente.');
        }

        return DB::transaction(function () use ($user, $cosmetic) {
            // verrou du joueur d'abord : l'achat et la dépense voient le même état
            User::whereKey($user->getKey())->lockForUpdate()->first();
            if (isset($this->player->owned($user)[$cosmetic->code])) {
                throw new ShopException('Tu as déjà cet article.');
            }
            try {
                $tx = $this->wallet->spend($user, $cosmetic->price, GoldTransaction::PURCHASE, $cosmetic->code);
            } catch (InsufficientGold $e) {
                throw new ShopException('Il te manque ' . ($e->amount - $e->balance) . ' pièces pour cet article.');
            }

            return CosmeticPurchase::create([
                'user_id'             => $user->getKey(),
                'cosmetic_id'         => $cosmetic->id,
                'price'               => $cosmetic->price,
                'gold_transaction_id' => $tx->id,
            ]);
        });
    }
}
