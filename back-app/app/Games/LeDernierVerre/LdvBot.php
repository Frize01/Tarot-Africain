<?php

namespace App\Games\LeDernierVerre;

/**
 * IA à règles du « Dernier Verre » : décide à la place d'un joueur absent (minuteur expiré).
 * Classe pure (aucun accès cache/DB) → testable seule. withMistakes() : variante faillible
 * (IA ajoutée dans un lobby) pour rester battable.
 *
 * Une carte = ['id' => int, 'rank' => 'as'|'dame'|'roi'|'joker'].
 */
class LdvBot
{
    private float $mistakeRate = 0.0;

    public function withMistakes(float $rate): static
    {
        $bot = clone $this;
        $bot->mistakeRate = max(0.0, min(1.0, $rate));

        return $bot;
    }

    private function slips(): bool
    {
        return $this->mistakeRate > 0 && mt_rand() / mt_getrandmax() < $this->mistakeRate;
    }

    private function isValid(array $card, string $rank): bool
    {
        return $card['rank'] === $rank || $card['rank'] === 'joker';
    }

    /**
     * Décision d'un tour : poser 1 à 3 cartes, ou dénoncer la pose précédente.
     *
     * @return array{action: 'play', cardIds: int[]}|array{action: 'challenge'}
     */
    public function decide(array $hand, string $tableRank, ?array $lastPlay, bool $firstOfRound): array
    {
        $valid = array_values(array_filter($hand, fn ($c) => $this->isValid($c, $tableRank)));

        // Dénoncer ? Plus l'adversaire a annoncé de cartes, et plus j'en tiens moi-même de conformes,
        // plus c'est louche (il m'en reste donc moins pour lui).
        if ($lastPlay !== null && !$firstOfRound) {
            $claimed    = $lastPlay['count'] ?? 1;
            $pChallenge = 0.1 + 0.18 * ($claimed - 1) + 0.09 * count($valid);
            if (count($hand) === 0) {
                $pChallenge = 1.0; // plus rien à jouer : forcé de dénoncer
            }
            if ($this->slips()) {
                $pChallenge += 0.25; // IA faillible : dénonce un peu à tort
            }
            if (mt_rand() / mt_getrandmax() < min(0.85, $pChallenge)) {
                return ['action' => 'challenge'];
            }
        }

        if (count($hand) === 0) {
            return ['action' => 'challenge']; // filet de sécurité
        }

        // Jeu franc (cartes conformes) la plupart du temps, sinon bluff (cartes non conformes).
        $bluff = $this->slips() || !(count($valid) > 0 && mt_rand() / mt_getrandmax() > 0.2);
        if (!$bluff && count($valid) > 0) {
            $pool = $valid;
        } else {
            $nonValid = array_values(array_filter($hand, fn ($c) => !$this->isValid($c, $tableRank)));
            $pool     = count($nonValid) ? $nonValid : $hand;
        }

        $n   = 1 + random_int(0, min(2, count($pool) - 1));
        $ids = array_map(fn ($c) => $c['id'], array_slice($pool, 0, $n));

        return ['action' => 'play', 'cardIds' => $ids];
    }
}
