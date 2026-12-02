<?php

namespace App\Http\Controllers;

use App\Models\{Game, GameResult};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Statistiques et classements, communs à tous les jeux (table game_results). */
class StatsController extends Controller
{
    /** Stats du joueur connecté (« Mon compte ») : totaux, par jeu, meilleure série, dernières parties. */
    public function me(Request $request)
    {
        $userId  = $request->user()->id;
        $results = GameResult::with('game:id,name,slug')
            ->where('user_id', $userId)
            ->orderBy('finished_at')
            ->orderBy('id')
            ->get();

        $played = $results->count();
        $wins   = $results->where('is_winner', true)->count();

        // meilleure série de victoires consécutives
        $best = $current = 0;
        foreach ($results as $r) {
            $current = $r->is_winner ? $current + 1 : 0;
            $best    = max($best, $current);
        }

        return response()->json([
            'played'        => $played,
            'wins'          => $wins,
            'winRate'       => $played ? (int) round($wins * 100 / $played) : 0,
            'bestWinStreak' => $best,
            'byGame'        => $results->groupBy('game_id')->map(fn ($rows) => [
                'slug'   => $rows->first()->game->slug,
                'name'   => $rows->first()->game->name,
                'played' => $rows->count(),
                'wins'   => $rows->where('is_winner', true)->count(),
            ])->values(),
            'recent'        => $results->reverse()->take(10)->values()->map(fn (GameResult $r) => [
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
        $rows = GameResult::query()
            ->join('users', 'users.id', '=', 'game_results.user_id')
            ->where('game_results.game_id', $game->id)
            ->where('users.is_guest', false)
            ->groupBy('game_results.user_id', 'users.firstname')
            ->select('game_results.user_id', 'users.firstname as name')
            ->selectRaw('COUNT(*) as games, SUM(CASE WHEN game_results.is_winner THEN 1 ELSE 0 END) as wins')
            ->orderByDesc('wins')
            ->orderByRaw('SUM(CASE WHEN game_results.is_winner THEN 1 ELSE 0 END) / COUNT(*) DESC')
            ->orderByDesc('games')
            ->limit(10)
            ->get();

        return response()->json($rows->values()->map(fn ($r, $i) => [
            'rank'    => $i + 1,
            'name'    => $r->name,
            'games'   => (int) $r->games,
            'wins'    => (int) $r->wins,
            'winRate' => round($r->wins * 100 / max(1, $r->games)) . ' %',
        ]));
    }
}
