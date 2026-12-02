<?php

namespace App\Http\Controllers\Admin;

use App\Achievements\AchievementService;
use App\Http\Controllers\Controller;
use App\Models\{Title, User};
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Administration des titres (routes /api/admin/titles, réservées aux admins) :
 * modifier le texte, créer un titre attribué à la main, attribuer / retirer un titre à un joueur.
 * Les titres liés à une condition restent déclarés dans le code (cf. README) ; une fois modifiés ici,
 * leur texte n'est plus repris du code (titles.edited_at).
 */
class AdminTitleController extends Controller
{
    public function __construct(private readonly AchievementService $achievements) {}

    /** Tous les titres, avec leur origine et leur nombre de détenteurs. */
    public function index()
    {
        $this->achievements->ensureSynced();
        $inCode = collect($this->achievements->catalog())->where('title', '!=', null)->pluck('code')
            ->merge(collect($this->achievements->titleCatalog())->pluck('code'))->flip();

        $titles = Title::with('achievement:id,label,description')->withCount('holders')
            ->orderBy('custom')->orderBy('sort')->orderBy('id')->get()
            // titre retiré du code (et pas créé ici) : plus utilisé, on ne l'affiche pas
            ->filter(fn (Title $t) => $t->custom || isset($inCode[$t->code]));

        return response()->json($titles->values()->map(fn (Title $t) => $this->present($t)));
    }

    /** Crée un titre attribué à la main (n'existe qu'en base). */
    public function store(Request $request)
    {
        $data  = $this->validated($request);
        $title = Title::create($data + [
            'code'      => 'custom_' . Str::lower(Str::random(10)),
            'custom'    => true,
            'edited_at' => now(),
            'sort'      => (int) Title::max('sort') + 1,
        ]);

        return response()->json($this->present($title->loadCount('holders')), 201);
    }

    /** Modifie le texte d'un titre ; il n'est plus repris du code ensuite. */
    public function update(Request $request, Title $title)
    {
        $title->update($this->validated($request) + ['edited_at' => now()]);

        return response()->json($this->present($title->load('achievement')->loadCount('holders')));
    }

    /** Titre du code : revient au texte défini dans le code. */
    public function reset(Title $title)
    {
        abort_if($title->custom, 422, "Ce titre a été créé ici : il n'a pas de texte d'origine.");
        $this->achievements->resetTitleText($title);

        return response()->json($this->present($title->fresh()->load('achievement')->loadCount('holders')));
    }

    /** Supprime un titre créé ici (ceux du code sont liés à une condition). */
    public function destroy(Title $title)
    {
        abort_unless($title->custom, 422, 'Seuls les titres créés ici peuvent être supprimés.');
        $title->delete(); // détenteurs supprimés, titre affiché remis à « aucun » (clés étrangères)

        return response()->noContent();
    }

    /** Joueurs qui ont ce titre (les plus récents d'abord). */
    public function holders(Title $title)
    {
        return response()->json(
            $title->holders()->orderByPivot('earned_at', 'desc')->limit(200)->get()
                ->map(fn (User $u) => $this->presentUser($u) + [
                    'earnedAt' => \Illuminate\Support\Carbon::parse($u->pivot->earned_at)->toIso8601String(),
                    'active'   => $u->active_title_id === $title->id,
                ]),
        );
    }

    public function grant(Request $request, Title $title)
    {
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id']);
        $user = User::findOrFail($data['user_id']);
        abort_if($user->is_guest, 422, "Un invité ne peut pas recevoir de titre.");

        $this->achievements->grantTitleTo($user, $title);

        return $this->holders($title);
    }

    public function revoke(Title $title, User $user)
    {
        $this->achievements->revokeTitleFrom($user, $title);

        return $this->holders($title);
    }

    /** Recherche de joueurs inscrits par prénom, nom ou email. */
    public function searchUsers(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';

        return response()->json(
            User::where('is_guest', false)
                ->where(fn ($w) => $w->where('firstname', 'like', $like)->orWhere('lastname', 'like', $like)->orWhere('email', 'like', $like))
                ->orderBy('firstname')->limit(20)->get()
                ->map(fn (User $u) => $this->presentUser($u)),
        );
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label'       => 'required|string|max:60',
            'description' => 'nullable|string|max:255',
            'hidden'      => 'boolean',
        ]);

        return ['label' => trim($data['label']), 'description' => $data['description'] ?? null, 'hidden' => (bool) ($data['hidden'] ?? false)];
    }

    private function present(Title $t): array
    {
        return [
            'id'          => $t->id,
            'code'        => $t->code,
            'label'       => $t->label,
            'description' => $t->description,
            'hidden'      => $t->hidden,
            // origine : débloqué par un succès, titre du code avec sa propre condition / à la main, créé ici
            'source'      => $t->custom ? 'custom' : ($t->achievement_id ? 'achievement' : 'code'),
            'achievement' => $t->achievement ? ['label' => $t->achievement->label, 'description' => $t->achievement->description] : null,
            'edited'      => !$t->custom && $t->edited_at !== null,
            'holders'     => (int) ($t->holders_count ?? 0),
        ];
    }

    private function presentUser(User $u): array
    {
        return ['id' => $u->id, 'firstname' => $u->firstname, 'lastname' => $u->lastname, 'email' => $u->email];
    }
}
