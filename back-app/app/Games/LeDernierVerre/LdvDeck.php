<?php

namespace App\Games\LeDernierVerre;

/**
 * Jeu du « Dernier Verre » : 20 cartes — 6 As, 6 Dames, 6 Rois, 2 Jokers.
 * Chaque carte : ['id' => int, 'rank' => 'as'|'dame'|'roi'|'joker'].
 * Le joker est « valide » pour n'importe quel rang annoncé.
 */
class LdvDeck
{
    public const RANKS = ['as', 'dame', 'roi'];

    /** Construit (et mélange) un paquet neuf de 20 cartes à ids stables pour la manche. */
    public function fresh(): array
    {
        $cards = [];
        $id    = 0;
        foreach (self::RANKS as $rank) {
            for ($i = 0; $i < 6; $i++) {
                $cards[] = ['id' => $id++, 'rank' => $rank];
            }
        }
        $cards[] = ['id' => $id++, 'rank' => 'joker'];
        $cards[] = ['id' => $id++, 'rank' => 'joker'];

        return collect($cards)->shuffle()->values()->all();
    }

    /** Distribue $cardsPerPlayer cartes à chaque joueur CONSCIENT (non éliminé par coma / abandon). */
    public function deal(array $deck, array $players, int $cardsPerPlayer, array $out): array
    {
        $hands    = collect($players)->mapWithKeys(fn ($p) => [$p['id'] => []])->all();
        $shuffled = collect($deck)->shuffle();
        $awake    = collect($players)->reject(fn ($p) => !empty($out[$p['id']]))->values();

        for ($i = 0; $i < $cardsPerPlayer; $i++) {
            foreach ($awake as $player) {
                $card = $shuffled->pop();
                if ($card) {
                    $hands[$player['id']][] = $card;
                }
            }
        }

        return $hands;
    }

    /** Une carte est conforme au rang annoncé si c'est ce rang… ou un joker. */
    public function isValid(array $card, string $rank): bool
    {
        return $card['rank'] === $rank || $card['rank'] === 'joker';
    }

    /** L'annonce (toutes les cartes posées sont du rang, jokers compris) était-elle vraie ? */
    public function claimTruthful(array $cards, string $rank): bool
    {
        foreach ($cards as $c) {
            if (!$this->isValid($c, $rank)) {
                return false;
            }
        }

        return true;
    }

    public function randomRank(): string
    {
        return self::RANKS[array_rand(self::RANKS)];
    }
}
