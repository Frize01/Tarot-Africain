<?php

namespace App\Cosmetics;

/**
 * Élément de personnalisation du personnage 3D, déclaré dans le code (un fichier par catégorie
 * dans App\Cosmetics\Catalog). Gratuit par défaut ; sinon débloqué par un succès ou attribué à la main :
 *
 *   Cosmetic::make('hat', 'hautdeforme', 'Haut-de-forme')->unlockedBy('veteran')
 *   Cosmetic::color('or', 'Or', '#d4a72c', ['hat', 'outfit', 'accent'])->unlockedBy('legend')
 *   Cosmetic::make('glasses', 'loupe', 'Loupe')->manual()
 *
 * Le code d'un élément est « catégorie.identifiant » (hat.feutre, color.or). Sa valeur est celle
 * stockée dans le look (users.look) : l'identifiant, sauf pour la carrure (nombre), la moustache
 * (booléen) et les couleurs (#rrggbb).
 * Le rendu 3D vit côté front (front-app/src/core/three/avatar.ts) : un nouvel élément s'y ajoute aussi.
 */
class Cosmetic
{
    public readonly string $code;
    private mixed $value;
    private ?string $hex = null;
    /** @var string[] palettes où une couleur est proposée (hair, hat, accent, outfit, shirt) */
    private array $palettes = [];
    private ?string $achievement = null;
    private bool $manual = false;
    private int $sort = 0;

    private function __construct(public readonly string $category, public readonly string $slug, private readonly string $label)
    {
        $this->code  = "{$category}.{$slug}";
        $this->value = $slug;
    }

    public static function make(string $category, string $slug, string $label): static
    {
        return new static($category, $slug, $label);
    }

    /** Couleur nommée, proposée dans les palettes indiquées. */
    public static function color(string $slug, string $label, string $hex, array $palettes): static
    {
        $c           = new static('color', $slug, $label);
        $c->hex      = strtolower($hex);
        $c->value    = $c->hex;
        $c->palettes = $palettes;

        return $c;
    }

    /** Valeur stockée dans le look quand elle diffère de l'identifiant (carrure, moustache). */
    public function value(mixed $value): static
    {
        $this->value = $value;

        return $this;
    }

    /** Débloqué en obtenant ce succès (code d'un succès de App\Rewards). */
    public function unlockedBy(string $achievementCode): static
    {
        $this->achievement = $achievementCode;

        return $this;
    }

    /** Attribué uniquement à la main (php artisan cosmetics:grant). */
    public function manual(): static
    {
        $this->manual = true;

        return $this;
    }

    public function placeInCatalog(int $sort): static
    {
        $this->sort = $sort;

        return $this;
    }

    public function getValue(): mixed { return $this->value; }
    public function getLabel(): string { return $this->label; }
    public function getHex(): ?string { return $this->hex; }
    public function getPalettes(): array { return $this->palettes; }
    public function getAchievement(): ?string { return $this->achievement; }
    public function isManual(): bool { return $this->manual; }
    public function getSort(): int { return $this->sort; }

    public function isFree(): bool
    {
        return $this->achievement === null && !$this->manual;
    }

    /** Même valeur que dans un look (comparaison souple pour les nombres et les couleurs). */
    public function matches(mixed $value): bool
    {
        if (is_float($this->value) || is_int($this->value)) {
            return is_numeric($value) && abs((float) $value - (float) $this->value) < 1e-6;
        }
        if (is_bool($this->value)) {
            return $value === $this->value;
        }

        return is_string($value) && strtolower($value) === $this->value;
    }
}
