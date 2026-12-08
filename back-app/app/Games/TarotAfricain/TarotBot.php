<?php

namespace App\Games\TarotAfricain;

/**
 * IA à règles du Tarot Africain : décide à la place d'un joueur absent (minuteur expiré).
 * Classe pure (aucun accès cache/DB) → réutilisable pour de futurs bots et testable seule.
 * withMistakes() : variante qui se trompe de temps en temps (IA ajoutée dans un lobby), pour
 * rester battable ; hasard via mt_rand (mt_srand dans les tests).
 *
 * Une carte = ['id' => int, 'value' => int|null, ...] ; value null = l'Excuse (0 ou 22 au choix).
 * Un pli   = [['playerId' => string, 'card' => carte, 'excuseValue' => 0|22|null], ...]
 */
class TarotBot
{
    private const MAX_VALUE = 21;

    /** part des décisions prises « de travers » (0 : toujours la meilleure décision de l'IA) */
    private float $mistakeRate = 0.0;

    /** Copie de l'IA qui se trompe dans $rate des décisions (annonce décalée de 1, carte moins bonne). */
    public function withMistakes(float $rate): static
    {
        $bot = clone $this;
        $bot->mistakeRate = max(0.0, min(1.0, $rate));

        return $bot;
    }

    /** Cette décision-ci est-elle une erreur ? */
    private function slips(): bool
    {
        return $this->mistakeRate > 0 && mt_rand() / mt_getrandmax() < $this->mistakeRate;
    }

    // =========================================================================
    // Annonce
    // =========================================================================

    /**
     * Estime le nombre de plis que la main peut gagner.
     *
     * @param int      $opponents nombre d'adversaires encore en vie
     * @param int|null $forbidden valeur interdite (règle du dernier annonceur), null sinon
     */
    public function announce(array $hand, int $opponents, int $cardsPerPlayer, ?int $forbidden = null): int
    {
        $expected = collect($hand)->sum(fn($card) => $this->winChance($card, $opponents));

        $count = (int) round($expected);
        if ($this->slips()) {
            $count += mt_rand(0, 1) ? 1 : -1; // s'estime un pli de trop ou de moins
        }
        $count = max(0, min($cardsPerPlayer, $count));

        if ($forbidden !== null && $count === $forbidden) {
            // valeur autorisée la plus proche de l'estimation, dans les bornes
            $candidates = array_filter(
                [$count - 1, $count + 1],
                fn($c) => $c >= 0 && $c <= $cardsPerPlayer
            );
            usort($candidates, fn($a, $b) => abs($a - $expected) <=> abs($b - $expected));
            $count = $candidates[0];
        }

        return $count;
    }

    /**
     * Annonce de la manche à 1 carte : l'IA ne voit pas sa carte, seulement celles des autres.
     * Elle estime la chance que sa carte (tirée parmi les cartes qu'elle ne voit pas) batte
     * la meilleure carte visible. L'Excuse d'un adversaire compte pour 22 s'il a annoncé 1.
     *
     * @param array<string, array> $visible       cartes des autres, par id joueur
     * @param array<string, int>   $announcements annonces déjà faites
     */
    public function announceBlind(array $visible, array $announcements, ?int $forbidden = null): int
    {
        $best = collect($visible)
            ->map(fn($card, $id) => $card['value'] ?? ((($announcements[$id] ?? 0) > 0) ? 22 : 0))
            ->max() ?? 0;

        // les 22 cartes du jeu (1..21 + Excuse) moins celles qu'on voit
        $seen    = collect($visible)->pluck('value')->all();
        $pool    = array_values(array_filter(
            array_merge(range(1, self::MAX_VALUE), [null]),
            fn($v) => !in_array($v, $seen, true)
        ));
        // notre Excuse jouée à 22 bat tout (sauf une Excuse adverse… impossible, il n'y en a qu'une)
        $beats   = count(array_filter($pool, fn($v) => $v === null || $v > $best));
        $count   = count($pool) > 0 && $beats / count($pool) > 0.5 ? 1 : 0;
        if ($this->slips()) {
            $count = 1 - $count; // mauvais pari
        }

        if ($forbidden !== null && $count === $forbidden) {
            $count = 1 - $count;
        }

        return $count;
    }

    /**
     * Probabilité grossière qu'une carte remporte un pli contre $opponents cartes au hasard.
     * L'Excuse jouée à 22 gagne à coup sûr.
     */
    public function winChance(array $card, int $opponents): float
    {
        if ($card['value'] === null) {
            return 1.0;
        }

        // chance qu'un adversaire ait moins : (v - 1) cartes plus faibles sur les 21 autres
        $beatOne = ($card['value'] - 1) / self::MAX_VALUE;

        return $beatOne ** max(1, $opponents);
    }

    // =========================================================================
    // Jeu
    // =========================================================================

    /**
     * Choisit la carte à jouer.
     *
     * @param int $needed plis encore nécessaires pour tenir l'annonce (annoncés - gagnés)
     * @return array{cardId: int, excuseValue: int|null}
     */
    public function chooseCard(array $hand, array $trick, int $needed): array
    {
        $wantsTrick = $needed > 0;

        // L'Excuse prend la valeur qui sert l'objectif : 22 pour gagner, 0 pour perdre.
        $options = collect($hand)->map(fn($card) => [
            'card'  => $card,
            'value' => $card['value'] ?? ($wantsTrick ? 22 : 0),
        ]);

        $best = collect($trick)->max(fn($play) => $play['card']['value'] ?? ($play['excuseValue'] ?? 0));

        if ($best === null) {
            // on entame : fort si on a besoin de plis, faible sinon
            $pick = $wantsTrick
                ? $options->sortByDesc('value')->first()
                : $options->sortBy('value')->first();
        } elseif ($wantsTrick) {
            // la plus petite carte qui gagne, sinon on se défausse de la plus faible
            $pick = $options->filter(fn($o) => $o['value'] > $best)->sortBy('value')->first()
                ?? $options->sortBy('value')->first();
        } else {
            // la plus forte carte qui perd (garde les petites pour plus tard),
            // sinon on gagne forcément : autant sacrifier la plus forte
            $pick = $options->filter(fn($o) => $o['value'] < $best)->sortByDesc('value')->first()
                ?? $options->sortByDesc('value')->first();
        }

        // erreur : une autre carte de la main, au hasard (l'Excuse garde la valeur qui sert l'objectif)
        if ($options->count() > 1 && $this->slips()) {
            $pick = $options->reject(fn ($o) => $o['card']['id'] === $pick['card']['id'])->random();
        }

        return [
            'cardId'      => $pick['card']['id'],
            'excuseValue' => $pick['card']['value'] === null ? $pick['value'] : null,
        ];
    }
}
