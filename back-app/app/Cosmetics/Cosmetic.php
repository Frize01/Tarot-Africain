<?php

namespace App\Cosmetics;

/**
 * Élément de personnalisation du personnage 3D, déclaré dans le code (un fichier par catégorie
 * dans App\Cosmetics\Catalog) :
 *
 *   Cosmetic::make('hat', 'hautdeforme', 'Haut-de-forme')
 *   Cosmetic::color('or', 'Or', '#d4a72c', ['hat', 'outfit', 'accent'])
 *
 * Gratuit tant qu'aucun succès ne le donne et qu'il n'a pas de prix ; les succès qui le donnent et le
 * prix en boutique se règlent dans l'administration. Un élément créé pour la boutique déclare son prix
 * de départ :   Cosmetic::make('hat', 'tricorne', 'Tricorne')->price(600)
 * (repris seulement à sa création en base ; ensuite c'est l'administration qui fait foi).
 * Rareté : les rangs des blasons (bronze, silver, gold, mythic), bronze par défaut :
 *   Cosmetic::make('hat', 'couronne', 'Couronne')->rarity('mythic')->price(750)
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
    private int $sort = 0;
    /** rangs, ceux des blasons (App\Rewards\Achievement::TIERS) */
    public const RARITIES = ['bronze', 'silver', 'gold', 'mythic'];

    private string $rarity = 'bronze';
    /** prix de départ en boutique (null : pas en vente à sa création) */
    private ?int $price = null;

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

    /** Prix de départ en boutique, en pièces d'or (cf. en-tête). */
    public function price(int $price): static
    {
        $this->price = $price;

        return $this;
    }

    /** Rareté (cf. en-tête). */
    public function rarity(string $rarity): static
    {
        if (!in_array($rarity, self::RARITIES, true)) {
            throw new \InvalidArgumentException("Rareté inconnue : {$rarity}");
        }
        $this->rarity = $rarity;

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
    public function getSort(): int { return $this->sort; }
    public function getPrice(): ?int { return $this->price; }
    public function getRarity(): string { return $this->rarity; }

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
