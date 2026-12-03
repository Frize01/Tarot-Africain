<?php

namespace App\Rewards;

use Closure;

/**
 * Condition d'obtention d'un succès ou d'un titre :
 *  - objectif chiffré sur les compteurs du joueur (player_stats) : total(), bestStreak(), gameTotal(), counter(), progress() ;
 *    affiché avec sa progression (ex. 12 / 50) ;
 *  - condition sur une partie qui vient de se terminer : onGame() ;
 *  - attribution à la main (administration, commande titles:grant) : manual() ;
 *  - titre débloqué par un succès : posée par Achievement::unlocks().
 */
final class Condition
{
    private const PROGRESS    = 'progress';
    private const GAME        = 'game';
    private const MANUAL      = 'manual';
    private const ACHIEVEMENT = 'achievement';

    private function __construct(
        private readonly string $type,
        private readonly ?int $goal = null,
        private readonly ?Closure $progress = null,
        private readonly ?Closure $check = null,
        private readonly ?string $achievement = null,
    ) {}

    /** Objectif chiffré quelconque : $progress(PlayerStatsView) >= $goal. */
    public static function progress(int $goal, Closure $progress): self
    {
        return new self(self::PROGRESS, goal: $goal, progress: $progress);
    }

    /** Total tous jeux confondus d'une colonne de player_stats (played, wins). */
    public static function total(string $field, int $goal): self
    {
        return self::progress($goal, fn (PlayerStatsView $s) => $s->total($field));
    }

    /** Meilleure série de victoires d'affilée, tous jeux confondus. */
    public static function bestStreak(int $goal): self
    {
        return self::progress($goal, fn (PlayerStatsView $s) => $s->best('best_streak'));
    }

    /** Colonne de player_stats pour un jeu (played, wins…). */
    public static function gameTotal(string $game, string $field, int $goal): self
    {
        return self::progress($goal, fn (PlayerStatsView $s) => $s->game($game, $field));
    }

    /** Cumul propre à un jeu (player_stats.counters, alimenté par le bilan de partie). */
    public static function counter(string $game, string $key, int $goal): self
    {
        return self::progress($goal, fn (PlayerStatsView $s) => $s->counter($game, $key));
    }

    /** Condition sur la partie qui vient de se terminer : $check(FinishedGame): bool. */
    public static function onGame(Closure $check): self
    {
        return new self(self::GAME, check: $check);
    }

    /** Pas de condition : attribué à la main. */
    public static function manual(): self
    {
        return new self(self::MANUAL);
    }

    /** @internal titre débloqué en même temps que ce succès (cf. Achievement::unlocks()) */
    public static function achievement(string $code): self
    {
        return new self(self::ACHIEVEMENT, achievement: $code);
    }

    /** Objectif chiffré (null si la condition n'en a pas). */
    public function goal(): ?int
    {
        return $this->goal;
    }

    /** Progression actuelle du joueur, plafonnée à l'objectif (null sans objectif chiffré). */
    public function progressFor(PlayerStatsView $stats): ?int
    {
        return $this->progress ? min($this->goal, ($this->progress)($stats)) : null;
    }

    public function isManual(): bool
    {
        return $this->type === self::MANUAL;
    }

    public function isOnGame(): bool
    {
        return $this->type === self::GAME;
    }

    /** Code du succès qui débloque ce titre (null sinon). */
    public function unlockingAchievement(): ?string
    {
        return $this->achievement;
    }

    /** Condition remplie ? Les titres d'un succès et les attributions à la main ne le sont jamais d'eux-mêmes. */
    public function isMet(PlayerStatsView $stats, ?FinishedGame $game): bool
    {
        return match ($this->type) {
            self::PROGRESS => ($this->progress)($stats) >= $this->goal,
            self::GAME     => $game !== null && ($this->check)($game),
            default        => false,
        };
    }
}
