<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AchievementRequest;
use App\Http\Resources\Admin\AdminAchievementResource;
use App\Models\Achievement;
use App\Rewards\{RewardCatalog, TitleService};
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Administration des succès : ce que chacun donne (titres, cosmétiques), et les succès spéciaux
 * (créés ici, sans condition, attribués à la main). Les succès du code se décrivent dans le code.
 * Attribution : AchievementHolderController.
 */
class AchievementController extends Controller
{
    public function __construct(private readonly RewardCatalog $catalog, private readonly TitleService $titles) {}

    /** Ceux du code dans leur ordre, puis les succès spéciaux. */
    public function index()
    {
        $this->catalog->ensureSynced();

        $achievements = $this->withDetails(Achievement::query())
            ->orderBy('custom')->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (Achievement $a) => $this->catalog->declares($a)); // retiré du code : plus affiché

        return AdminAchievementResource::collection($achievements->values());
    }

    public function show(Achievement $achievement)
    {
        abort_if(!$this->catalog->declares($achievement), 404);

        return AdminAchievementResource::make($this->withDetails(Achievement::whereKey($achievement->id))->firstOrFail());
    }

    /** Crée un succès spécial. */
    public function store(AchievementRequest $request)
    {
        $achievement = Achievement::create($request->text() + [
            'code'   => 'special_' . Str::lower(Str::random(10)),
            'custom' => true,
            'sort'   => 1000,
        ]);

        return $this->show($achievement)->response()->setStatusCode(201);
    }

    /** Modifie le texte d'un succès spécial. */
    public function update(AchievementRequest $request, Achievement $achievement)
    {
        abort_unless($achievement->custom, 422, 'Ce succès est défini dans le code : son texte se modifie dans le code.');
        $achievement->update($request->text());

        return $this->show($achievement);
    }

    /** Supprime un succès spécial : ses détenteurs perdent ce qu'il leur donnait. */
    public function destroy(Achievement $achievement)
    {
        abort_unless($achievement->custom, 422, 'Seuls les succès spéciaux peuvent être supprimés.');
        $achievement->delete();
        $this->titles->forgetUnowned();

        return response()->noContent();
    }

    /** Ce que le succès donne : remplace ses titres et ses cosmétiques (effet immédiat pour ses détenteurs). */
    public function rewards(Request $request, Achievement $achievement)
    {
        $data = $request->validate([
            'title_ids'      => 'present|array',
            'title_ids.*'    => 'integer|exists:titles,id',
            'cosmetic_ids'   => 'present|array',
            'cosmetic_ids.*' => 'integer|exists:cosmetics,id',
        ]);
        $achievement->titles()->sync($data['title_ids']);
        $achievement->cosmetics()->sync($data['cosmetic_ids']);
        $this->titles->forgetUnowned();

        return $this->show($achievement);
    }

    private function withDetails($query)
    {
        return $query->with('game:id,slug,name', 'titles:id,label', 'cosmetics:id,code,category,label,value')->withCount('holders');
    }
}
