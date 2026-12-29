<?php

namespace App\Cosmetics;

use App\Cosmetics\Catalog;
use App\Models\Cosmetic as CosmeticRecord;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};
use LogicException;

/**
 * Catalogue des éléments de personnalisation : un fichier par catégorie (App\Cosmetics\Catalog),
 * recopié en base (table cosmetics) dès qu'il change, comme le catalogue des succès.
 * Le code décrit les éléments ; la base dit quels succès les donnent (achievement_cosmetic) et leur prix
 * en boutique (cosmetics.price), réglés dans l'administration.
 */
class CosmeticCatalog
{
    /** Catégories, dans l'ordre du miroir. */
    public const SETS = [
        Catalog\Skins::class, Catalog\Moods::class, Catalog\Hairs::class, Catalog\Hats::class,
        Catalog\Beards::class, Catalog\Mustaches::class, Catalog\Glasses::class, Catalog\Necks::class,
        Catalog\Builds::class, Catalog\Colors::class,
    ];

    /** @var Collection<string, Cosmetic>|null code => élément */
    private ?Collection $items = null;

    /** @return Collection<string, Cosmetic> */
    public function all(): Collection
    {
        if ($this->items === null) {
            $items = [];
            foreach (self::SETS as $class) {
                foreach (app($class)->items() as $item) {
                    $items[] = $item->placeInCatalog(count($items));
                }
            }
            $codes = array_map(fn (Cosmetic $c) => $c->code, $items);
            if ($twice = array_unique(array_diff_assoc($codes, array_unique($codes)))) {
                throw new LogicException('Élément de personnalisation déclaré deux fois : ' . implode(', ', $twice));
            }
            $this->items = collect($items)->keyBy('code');
        }

        return $this->items;
    }

    public function get(string $code): ?Cosmetic
    {
        return $this->all()->get($code);
    }

    /** @return Collection<string, Cosmetic> éléments d'une catégorie */
    public function category(string $category): Collection
    {
        return $this->all()->filter(fn (Cosmetic $c) => $c->category === $category);
    }

    /** Élément de la catégorie dont la valeur est $value (null si aucun). */
    public function find(string $category, mixed $value): ?Cosmetic
    {
        return $this->category($category)->first(fn (Cosmetic $c) => $c->matches($value));
    }

    /** Couleur proposée dans la palette $palette dont la valeur est $hex. */
    public function findColor(string $palette, mixed $hex): ?Cosmetic
    {
        return $this->category('color')->first(fn (Cosmetic $c) => in_array($palette, $c->getPalettes(), true) && $c->matches($hex));
    }

    /** Recopie le catalogue en base s'il a changé depuis la dernière fois. */
    public function ensureSynced(): void
    {
        $hash = md5(json_encode($this->all()->map(fn (Cosmetic $c) => $this->row($c))));
        if (Cache::get('cosmetics:catalog:v2') === $hash && CosmeticRecord::exists()) {
            return;
        }
        DB::transaction(function () {
            foreach ($this->all() as $c) {
                $record = CosmeticRecord::firstOrNew(['code' => $c->code])->fill($this->row($c));
                // prix de départ : seulement à la création, ensuite l'administration fait foi
                if (!$record->exists) {
                    $record->price = $c->getPrice();
                }
                $record->save();
            }
        });
        Cache::forever('cosmetics:catalog:v2', $hash);
    }

    private function row(Cosmetic $c): array
    {
        return [
            'category'    => $c->category,
            'label'       => $c->getLabel(),
            'value'       => $c->getValue(),
            'palettes'    => $c->getPalettes() ?: null,
            'sort'        => $c->getSort(),
        ];
    }
}
