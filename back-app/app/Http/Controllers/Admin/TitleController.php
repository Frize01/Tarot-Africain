<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TitleRequest;
use App\Http\Resources\Admin\AdminTitleResource;
use App\Models\Title;
use App\Rewards\{RewardCatalog, TitleEffect};
use Illuminate\Support\Str;

/**
 * Administration des titres : tous les voir ; créer, modifier et supprimer les titres attribués à la main.
 * Les titres du code (texte et condition) se changent dans le code.
 */
class TitleController extends Controller
{
    public function __construct(private readonly RewardCatalog $catalog) {}

    /** Tous les titres, avec leur origine et leur nombre de détenteurs. */
    public function index()
    {
        $this->catalog->ensureSynced();

        $titles = Title::with('achievement:id,label,description')->withCount('holders')
            ->orderBy('custom')->orderBy('sort')->orderBy('id')->get()
            // titre retiré du code (et pas créé ici) : plus utilisé, on ne l'affiche pas
            ->filter(fn (Title $t) => $t->custom || $this->catalog->declares($t));

        return AdminTitleResource::collection($titles->values());
    }

    /** Effets visuels disponibles (choix dans le formulaire). */
    public function effects()
    {
        return response()->json(TitleEffect::options());
    }

    public function show(Title $title)
    {
        return AdminTitleResource::make($title->load('achievement:id,label,description')->loadCount('holders'));
    }

    /** Crée un titre attribué à la main (n'existe qu'en base). */
    public function store(TitleRequest $request)
    {
        $title = Title::create($request->text() + [
            'code'      => 'custom_' . Str::lower(Str::random(10)),
            'custom'    => true,
            'sort'      => (int) Title::max('sort') + 1,
        ]);

        return AdminTitleResource::make($title->loadCount('holders'))->response()->setStatusCode(201);
    }

    /** Modifie un titre créé ici (ceux du code se modifient dans le code). */
    public function update(TitleRequest $request, Title $title)
    {
        abort_unless($title->custom, 422, 'Ce titre est défini dans le code : il se modifie dans le code.');
        $title->update($request->text());

        return $this->show($title);
    }

    /** Supprime un titre créé ici (ceux du code sont liés à une condition). */
    public function destroy(Title $title)
    {
        abort_unless($title->custom, 422, 'Seuls les titres créés ici peuvent être supprimés.');
        $title->delete(); // détenteurs supprimés, titre affiché remis à « aucun » (clés étrangères)

        return response()->noContent();
    }
}
