<?php

namespace App\Http\Controllers\Admin;

use App\Cosmetics\{Cosmetic as CatalogItem, CosmeticCatalog};
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\{AdminAchievementResource, AdminUserResource};
use App\Models\{Achievement, Cosmetic};
use App\Rewards\RewardCatalog;
use Illuminate\Http\Request;

/**
 * Éléments de personnalisation (ils se définissent dans le code, cf. README).
 * Un élément est gratuit tant qu'aucun succès ne le donne (réglé sur la page du succès) et qu'il n'a
 * pas de prix en boutique (réglé ici).
 */
class CosmeticController extends Controller
{
    public function __construct(private readonly CosmeticCatalog $catalog, private readonly RewardCatalog $rewards) {}

    public function index()
    {
        $this->catalog->ensureSynced();
        $this->rewards->ensureSynced();
        $records = $this->withDetails(Cosmetic::query())->get()->keyBy('code');

        return response()->json($this->catalog->all()->values()->map(fn (CatalogItem $c) => $this->item($c, $records[$c->code]))->all());
    }

    public function show(Cosmetic $cosmetic)
    {
        $item = $this->catalog->get($cosmetic->code);
        abort_if(!$item, 404);

        return response()->json($this->item($item, $this->withDetails(Cosmetic::whereKey($cosmetic->id))->firstOrFail()));
    }

    /** Joueurs qui l'ont (par un de leurs succès), les plus récents d'abord. */
    public function holders(Cosmetic $cosmetic)
    {
        return AdminUserResource::collection($cosmetic->holders()->orderByDesc('earned_at')->limit(200)->get());
    }

    /** Prix en boutique (null : retiré de la vente). */
    public function price(Request $request, Cosmetic $cosmetic)
    {
        abort_if(!$this->catalog->get($cosmetic->code), 404);
        $data = $request->validate(['price' => ['nullable', 'integer', 'min:1', 'max:1000000']]);
        $cosmetic->update(['price' => $data['price'] ?? null]);

        return $this->show($cosmetic);
    }

    private function withDetails($query)
    {
        return $query->withHoldersCount()->withCount('purchases')->with('achievements:id,label,icon,tier,custom,hidden');
    }

    private function item(CatalogItem $c, Cosmetic $record): array
    {
        return [
            'id'           => $record->id,
            'code'         => $c->code,
            'category'     => $c->category,
            'label'        => $c->getLabel(),
            'hex'          => $c->getHex(),
            'rarity'       => $c->getRarity(),
            // free = tout le monde l'a ; achievement = donné par un ou plusieurs succès ; shop = seulement en vente
            'source'       => $record->achievements->isNotEmpty() ? 'achievement' : ($record->price !== null ? 'shop' : 'free'),
            'price'        => $record->price,
            'purchases'    => (int) $record->purchases_count,
            'achievements' => $record->achievements->map(fn (Achievement $a) => AdminAchievementResource::brief($a))->values(),
            'holders'      => (int) $record->holders_count,
        ];
    }
}
