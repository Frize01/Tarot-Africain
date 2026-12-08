<?php

namespace App\Rewards;

/**
 * Succès (blason) déclaré dans le code : un code stable, un texte, une condition d'obtention.
 *
 *   Achievement::make('ta_metronome', 'Métronome')->icon('🎯')
 *       ->description('Réussir 50 manches sans perdre de vie')
 *       ->when(Condition::counter('tarot_africain', 'perfectRounds', 50));
 *
 * Ce qu'il donne (titres, cosmétiques) se règle dans l'administration. Le code fait le lien avec
 * la base : il ne doit plus changer une fois en prod ; le reste peut changer.
 */
class Achievement
{
    protected ?string $icon = null;
    protected string $description = '';
    protected bool $hidden = false;
    protected ?Condition $condition = null;
    /** slug du jeu (null = tous les jeux) et ordre d'affichage : posés par RewardCatalog */
    protected ?string $game = null;
    protected int $sort = 0;

    final public function __construct(public readonly string $code, protected string $label) {}

    public static function make(string $code, string $label): static
    {
        return new static($code, $label);
    }

    public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /** Secret : nom et description cachés tant qu'il n'est pas obtenu (comme ce qu'il donne). */
    public function hidden(bool $hidden = true): static
    {
        $this->hidden = $hidden;

        return $this;
    }

    public function when(Condition $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function getIcon(): ?string { return $this->icon; }
    public function getLabel(): string { return $this->label; }
    public function getDescription(): string { return $this->description; }
    public function isHidden(): bool { return $this->hidden; }
    public function getCondition(): ?Condition { return $this->condition; }
    public function getGame(): ?string { return $this->game; }
    public function getSort(): int { return $this->sort; }

    /** @internal RewardCatalog : rattache au jeu de sa liste et fixe l'ordre d'affichage */
    public function placeInCatalog(?string $game, int $sort): static
    {
        $this->game = $game;
        $this->sort = $sort;

        return $this;
    }

    /** Obtenu par ce joueur ? (une condition sur une partie ne vaut que pour les parties de son jeu) */
    public function isMetBy(PlayerStatsView $stats, ?FinishedGame $game): bool
    {
        if (!$this->condition) {
            return false;
        }
        if ($this->condition->isOnGame() && $this->game !== null && $game?->game !== $this->game) {
            return false;
        }

        return $this->condition->isMet($stats, $game);
    }
}
