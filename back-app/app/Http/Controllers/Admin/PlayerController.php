<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\{AdminAchievementResource, AdminTitleResource, AdminUserResource};
use App\Models\{Achievement, GameResult, PlayerStat, Title, User};
use App\Rewards\RewardCatalog;
use App\Cosmetics\{Cosmetic as CatalogItem, CosmeticCatalog};
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

/**
 * Joueurs inscrits (les invités n'apparaissent pas) : recherche, fiche (stats, succès, titres,
 * dernières parties, cosmétiques à débloquer), rôle admin. Titres, succès et cosmétiques
 * s'attribuent via TitleHolderController, AchievementHolderController et CosmeticController.
 */
class PlayerController extends Controller
{
    public function __construct(private readonly RewardCatalog $catalog, private readonly CosmeticCatalog $cosmetics) {}

    /** Recherche par prénom, nom ou email (2 caractères minimum) ; sans recherche : les derniers inscrits. */
    public function index(Request $request)
    {
        $q     = trim((string) $request->query('q', ''));
        $query = User::where('is_guest', false);

        if ($q !== '') {
            if (mb_strlen($q) < 2) {
                return AdminUserResource::collection([]);
            }
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(fn ($w) => $w->where('firstname', 'like', $like)->orWhere('lastname', 'like', $like)->orWhere('email', 'like', $like))
                ->orderBy('firstname');
        } else {
            $query->latest('id');
        }

        return AdminUserResource::collection($query->limit(20)->get());
    }

    /** Fiche d'un joueur. */
    public function show(User $player)
    {
        abort_if($player->is_guest, 404);
        $this->catalog->ensureSynced();

        $stats  = PlayerStat::with('game:id,slug,name')->where('user_id', $player->id)->get();
        $played = (int) $stats->sum('played');
        $wins   = (int) $stats->sum('wins');

        $achievements = Achievement::earnedBy($player)->with('game:id,slug,name', 'title:id,achievement_id,label')
            ->orderBy('sort')->get()
            ->filter(fn (Achievement $a) => $a->earned_at || $this->catalog->declares($a));
        $titles = Title::earnedBy($player)->with('achievement:id,label,description')
            ->orderBy('custom')->orderBy('sort')->orderBy('titles.id')->get()
            ->filter(fn (Title $t) => $t->earned_at || $t->custom || $this->catalog->declares($t));

        return response()->json([
            'player'        => AdminUserResource::make($player),
            'activeTitleId' => $player->active_title_id,
            'stats'         => [
                'played'     => $played,
                'wins'       => $wins,
                'winRate'    => $played ? (int) round($wins * 100 / $played) : 0,
                'bestStreak' => (int) $stats->max('best_streak'),
                'byGame'     => $stats->map(fn (PlayerStat $s) => [
                    'slug' => $s->game->slug, 'name' => $s->game->name, 'played' => $s->played, 'wins' => $s->wins,
                ])->values(),
            ],
            'achievements'  => AdminAchievementResource::collection($achievements->values()),
            'titles'        => AdminTitleResource::collection($titles->values()),
            'cosmetics'     => $this->lockedCosmetics($player),
            'recentGames'   => GameResult::with('game:id,name')->where('user_id', $player->id)
                ->orderByDesc('finished_at')->orderByDesc('id')->limit(10)->get()
                ->map(fn (GameResult $r) => [
                    'game'       => $r->game->name,
                    'finishedAt' => $r->finished_at->toIso8601String(),
                    'rank'       => $r->rank,
                    'players'    => $r->players,
                    'won'        => $r->is_winner,
                ]),
        ]);
    }

    /**
     * Cosmétiques à débloquer (les gratuits, tout le monde les a) et comment ce joueur les a :
     * via = achievement (par son succès), grant (attribué à la main), null (pas encore).
     */
    private function lockedCosmetics(User $player): array
    {
        $this->cosmetics->ensureSynced();
        $ids     = \App\Models\Cosmetic::pluck('id', 'code');
        $granted = DB::table('user_cosmetics')->where('user_id', $player->id)->pluck('granted_at', 'cosmetic_id');
        $earned  = $player->achievements()->pluck('achievements.code')->flip();

        return $this->cosmetics->all()->reject(fn (CatalogItem $c) => $c->isFree())->values()
            ->map(function (CatalogItem $c) use ($ids, $granted, $earned) {
                $id        = $ids[$c->code];
                $byAchieve = $c->getAchievement() && isset($earned[$c->getAchievement()]);

                return [
                    'id'        => $id,
                    'code'      => $c->code,
                    'category'  => $c->category,
                    'label'     => $c->getLabel(),
                    'hex'       => $c->getHex(),
                    'via'       => isset($granted[$id]) ? 'grant' : ($byAchieve ? 'achievement' : null),
                    'grantedAt' => isset($granted[$id]) ? \Illuminate\Support\Carbon::parse($granted[$id])->toIso8601String() : null,
                ];
            })->all();
    }

    /** Rôle admin (on ne peut pas se le retirer à soi-même). */
    public function update(Request $request, User $player)
    {
        abort_if($player->is_guest, 404);
        $data = $request->validate(['is_admin' => 'required|boolean']);
        abort_if(!$data['is_admin'] && $player->is($request->user()), 422, 'Tu ne peux pas te retirer ton propre accès admin.');

        $player->forceFill(['is_admin' => $data['is_admin']])->save();

        return AdminUserResource::make($player);
    }
}
