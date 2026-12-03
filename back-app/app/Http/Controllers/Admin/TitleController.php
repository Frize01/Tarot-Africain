<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RewardTextRequest;
use App\Http\Resources\Admin\AdminTitleResource;
use App\Models\Title;
use App\Rewards\RewardCatalog;
use Illuminate\Support\Str;

/**
 * Administration des titres : modifier le texte, créer un titre attribué à la main, le supprimer.
 * Les titres liés à une condition restent déclarés dans le code ; une fois modifiés ici,
 * leur texte n'est plus repris du code (edited_at).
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

    public function show(Title $title)
    {
        return AdminTitleResource::make($title->load('achievement:id,label,description')->loadCount('holders'));
    }

    /** Crée un titre attribué à la main (n'existe qu'en base). */
    public function store(RewardTextRequest $request)
    {
        $title = Title::create($request->text() + [
            'code'      => 'custom_' . Str::lower(Str::random(10)),
            'custom'    => true,
            'edited_at' => now(),
            'sort'      => (int) Title::max('sort') + 1,
        ]);

        return AdminTitleResource::make($title->loadCount('holders'))->response()->setStatusCode(201);
    }

    /** Modifie le texte ; il n'est plus repris du code ensuite. */
    public function update(RewardTextRequest $request, Title $title)
    {
        $title->update($request->text() + ['edited_at' => now()]);

        return $this->show($title);
    }

    /** Titre du code : revient au texte défini dans le code. */
    public function reset(Title $title)
    {
        abort_if($title->custom, 422, "Ce titre a été créé ici : il n'a pas de texte d'origine.");
        $this->catalog->resetText($title);

        return $this->show($title->fresh());
    }

    /** Supprime un titre créé ici (ceux du code sont liés à une condition). */
    public function destroy(Title $title)
    {
        abort_unless($title->custom, 422, 'Seuls les titres créés ici peuvent être supprimés.');
        $title->delete(); // détenteurs supprimés, titre affiché remis à « aucun » (clés étrangères)

        return response()->noContent();
    }
}
