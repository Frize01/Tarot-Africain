<?php

namespace App\Http\Controllers\Admin;

use App\Cosmetics\{Cosmetic as CatalogItem, CosmeticCatalog};
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\{Achievement, Cosmetic, User};
use Illuminate\Http\Request;

/**
 * Éléments de personnalisation (consultation : ils se définissent dans le code, cf. README) et
 * attribution à la main (table user_cosmetics). Ceux d'un succès s'obtiennent avec le succès.
 */
class CosmeticController extends Controller
{
    public function __construct(private readonly CosmeticCatalog $catalog) {}

    public function index()
    {
        $this->catalog->ensureSynced();
        app(\App\Rewards\RewardCatalog::class)->ensureSynced(); // succès qui débloquent
        $records = Cosmetic::withCount('holders')->get()->keyBy('code');

        return response()->json($this->catalog->all()->values()->map(fn (CatalogItem $c) => $this->item($c, $records[$c->code]))->all());
    }

    public function show(Cosmetic $cosmetic)
    {
        $item = $this->catalog->get($cosmetic->code);
        abort_if(!$item, 404);
        $cosmetic->loadCount('holders');

        return response()->json($this->item($item, $cosmetic));
    }

    /** Attribués à la main, les plus récents d'abord. */
    public function holders(Cosmetic $cosmetic)
    {
        return AdminUserResource::collection($cosmetic->holders()->orderByPivot('granted_at', 'desc')->limit(200)->get());
    }

    public function grant(Request $request, Cosmetic $cosmetic)
    {
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id']);
        $user = User::findOrFail($data['user_id']);
        abort_if($user->is_guest, 422, 'Un invité ne peut pas recevoir de cosmétique.');
        abort_if($this->catalog->get($cosmetic->code)?->isFree() ?? true, 422, 'Cet élément est gratuit : tout le monde l’a déjà.');

        $cosmetic->holders()->syncWithoutDetaching([$user->id => ['granted_at' => now()]]);

        return $this->holders($cosmetic);
    }

    public function revoke(Cosmetic $cosmetic, User $user)
    {
        $cosmetic->holders()->detach($user->id);

        return $this->holders($cosmetic);
    }

    private function item(CatalogItem $c, Cosmetic $record): array
    {
        $achievement = $c->getAchievement() ? Achievement::where('code', $c->getAchievement())->first(['id', 'label', 'description']) : null;

        return [
            'id'          => $record->id,
            'code'        => $c->code,
            'category'    => $c->category,
            'label'       => $c->getLabel(),
            'hex'         => $c->getHex(),
            // free = tout le monde l'a ; achievement = débloqué par un succès ; manual = attribué à la main seulement
            'source'      => $c->isFree() ? 'free' : ($c->isManual() ? 'manual' : 'achievement'),
            'achievement' => $achievement ? ['id' => $achievement->id, 'label' => $achievement->label, 'description' => $achievement->description] : null,
            'holders'     => (int) ($record->holders_count ?? 0),
        ];
    }
}
