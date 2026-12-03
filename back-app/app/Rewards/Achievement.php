<?php

namespace App\Rewards;

/**
 * Succès (blason) déclaré dans le code, qui peut débloquer un titre :
 *
 *   Achievement::make('ta_metronome', 'Métronome')->icon('🎯')
 *       ->description('Réussir 50 manches sans perdre de vie')
 *       ->when(Condition::counter('tarot_africain', 'perfectRounds', 50))
 *       ->unlocks(Title::make('ta_metronome', 'Le Métronome'));
 */
class Achievement extends Reward
{
    protected ?string $icon = null;
    protected ?Title $title = null;

    public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /** Titre obtenu en même temps que ce succès (secret si le succès l'est). */
    public function unlocks(Title $title): static
    {
        $this->title = $title->when(Condition::achievement($this->code));

        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function getTitle(): ?Title
    {
        return $this->title;
    }

    public function placeInCatalog(?string $game, int $sort): static
    {
        $this->title?->placeInCatalog($game, $sort);

        return parent::placeInCatalog($game, $sort);
    }
}
