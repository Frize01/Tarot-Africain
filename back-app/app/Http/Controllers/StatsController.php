<?php

namespace App\Http\Controllers;

use App\Http\Resources\TitleResource;
use App\Models\{Game, GameResult, GameSummary, PlayerStat, Title};
use App\Rewards\{PlayerRewards, TitleService};
use Illuminate\Http\Request;

/**
 * Statistiques, classements, succès et titres, communs à tous les jeux.
 * Les totaux viennent des compteurs (player_stats), mis à jour une fois par partie.
 */
class StatsController extends Controller
{
    public function __construct(
        private readonly PlayerRewards $rewards,
        private readonly TitleService $titles,
    ) {}

    /** Stats du joueur connecté (« Mon compte ») : totaux, par jeu, meilleure série, 4 dernières parties. */
    public function me(Request $request)
    {
        $userId = $request->user()->id;
        $stats  = PlayerStat::with('game:id,name,slug')->where('user_id', $userId)->get();
        $played = (int) $stats->sum('played');
        $wins   = (int) $stats->sum('wins');

        $recent = GameResult::with('game:id,name,slug')
            ->where('user_id', $userId)
            ->orderByDesc('finished_at')->orderByDesc('id')
            ->limit(4) // registre de l'Aperçu (même nombre que ses squelettes de chargement)
            ->get();
        $withSummary = GameSummary::whereIn('room_id', $recent->pluck('room_id'))->pluck('room_id')->flip();

        return response()->json([
            'played'        => $played,
            'wins'          => $wins,
            'winRate'       => $played ? (int) round($wins * 100 / $played) : 0,
            'bestWinStreak' => (int) $stats->max('best_streak'),
            'byGame'        => $stats->map(fn (PlayerStat $s) => [
                'slug'     => $s->game->slug,
                'name'     => $s->game->name,
                'played'   => $s->played,
                'wins'     => $s->wins,
                'counters' => (object) ($s->counters ?? []),
            ])->values(),
            'recent'        => $recent->map(fn (GameResult $r) => [
                'roomId'     => $r->room_id,
                'hasSummary' => $withSummary->has($r->room_id),
                'game'       => $r->game->name,
                'slug'       => $r->game->slug,
                'finishedAt' => $r->finished_at->toIso8601String(),
                'rank'       => $r->rank,
                'players'    => $r->players,
                'won'        => $r->is_winner,
                'score'      => $r->score,
            ]),
        ]);
    }

    /** Classement d'un jeu : les joueurs inscrits (pas les invités) qui ont le plus de victoires, puis le meilleur taux. */
    public function leaderboard(Game $game)
    {
        $rows = PlayerStat::query()
            ->join('users', 'users.id', '=', 'player_stats.user_id')
            ->where('player_stats.game_id', $game->id)
            ->where('users.is_guest', false)
            ->where('player_stats.played', '>', 0)
            ->select('users.firstname as name', 'users.active_title_id', 'player_stats.played as games', 'player_stats.wins')
            ->orderByDesc('player_stats.wins')
            ->orderByRaw('player_stats.wins / player_stats.played DESC')
            ->orderByDesc('player_stats.played')
            ->limit(10)
            ->get();
        $titles = Title::whereIn('id', $rows->pluck('active_title_id')->filter())->get()->keyBy('id');

        return response()->json($rows->values()->map(fn ($r, $i) => [
            'rank'    => $i + 1,
            'name'    => $r->name,
            'title'   => isset($titles[$r->active_title_id]) ? TitleResource::make($titles[$r->active_title_id]) : null,
            'games'   => (int) $r->games,
            'wins'    => (int) $r->wins,
            'winRate' => round($r->wins * 100 / max(1, $r->games)) . ' %',
        ]));
    }

    /** Succès (avec progression) et titres du joueur connecté. */
    public function achievements(Request $request)
    {
        return response()->json($this->rewards->forUser($request->user()));
    }

    /** Choisit le titre affiché à côté du pseudo (null = aucun). */
    public function setTitle(Request $request)
    {
        $data = $request->validate(['title_id' => 'nullable|integer']);
        $this->titles->setActive($request->user(), $data['title_id'] ?? null);

        return response()->json($this->rewards->forUser($request->user()->fresh()));
    }
}
