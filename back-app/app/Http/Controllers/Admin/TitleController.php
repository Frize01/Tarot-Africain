<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TitleRequest;
use App\Http\Resources\Admin\{AdminTitleResource, AdminUserResource};
use App\Models\Title;
use App\Rewards\{RewardCatalog, TitleEffect};
use Illuminate\Support\Str;

/**
 * Administration des titres : créer, renommer, choisir l'effet, supprimer. Un joueur a un titre
 * s'il a un succès qui le donne (réglé sur la page du succès).
 */
class TitleController extends Controller
{
    public function __construct(private readonly RewardCatalog $catalog) {}

    public function index()
    {
        return AdminTitleResource::collection($this->withDetails(Title::query())->orderBy('sort')->orderBy('id')->get());
    }

    /** Effets visuels disponibles (choix dans le formulaire). */
    public function effects()
    {
        return response()->json(TitleEffect::options());
    }

    public function show(Title $title)
    {
        return AdminTitleResource::make($this->withDetails(Title::whereKey($title->id))->firstOrFail());
    }

    public function store(TitleRequest $request)
    {
        $title = Title::create($request->text() + [
            'code' => 't_' . Str::lower(Str::random(10)),
            'sort' => (int) Title::max('sort') + 1,
        ]);

        return $this->show($title)->response()->setStatusCode(201);
    }

    public function update(TitleRequest $request, Title $title)
    {
        $title->update($request->text());

        return $this->show($title);
    }

    /** Supprime le titre : ceux qui l'affichaient n'ont plus de titre (clé étrangère). */
    public function destroy(Title $title)
    {
        $title->delete();

        return response()->noContent();
    }

    /** Joueurs qui l'ont (par un de leurs succès), les plus récents d'abord. */
    public function holders(Title $title)
    {
        $users = $title->holders()->orderByDesc('earned_at')->limit(200)->get()
            ->each(fn ($u) => $u->setAttribute('title_active', $u->active_title_id === $title->id));

        return AdminUserResource::collection($users);
    }

    private function withDetails($query)
    {
        $this->catalog->ensureSynced(); // texte des succès qui le donnent

        return $query->withHoldersCount()->with('achievements:id,label,icon,tier,custom,hidden');
    }
}
