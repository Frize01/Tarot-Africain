<?php

namespace App\Achievements;

/** Une partie terminée, vue par un joueur : ce que les conditions « check » des succès examinent. */
class FinishedGame
{
    public function __construct(
        public readonly string $game,        // slug du jeu
        public readonly int    $rank,
        public readonly bool   $isWinner,
        public readonly int    $players,     // nombre de joueurs
        public readonly ?int   $score,
        /** bilan de la partie (propre au jeu, cf. GameSummaries) ; null si absent */
        public readonly ?array $summary,
        /** entrée du joueur dans le bilan ($summary['players'][]) ; null si absente */
        public readonly ?array $me,
    ) {}

    /** Statistique du joueur dans le bilan de cette partie (0 si absente). */
    public function stat(string $key): int
    {
        return (int) ($this->me['stats'][$key] ?? 0);
    }
}
