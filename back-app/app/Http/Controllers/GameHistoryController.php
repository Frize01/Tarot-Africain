<?php

namespace App\Http\Controllers;

use App\Game\Contracts\GameStats;
use App\Models\{Game, GameResult, GameSummary, PlayerStat};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * « Mon compte › Parties » : historique complet du joueur connecté et aperçu de ses résultats.
 * Tout est lu dans game_results / game_summaries / player_stats, écrits une fois à la fin de chaque partie.
 */
class GameHistoryController extends Controller
{
    private const PER_PAGE = 10; // par défaut (per_page : 1 à 20)
    private const FORM     = 10; // nombre de parties de la « forme récente »

    /** Historique paginé, filtrable par jeu, résultat (win / loss) et période (7 / 30 jours) ; per_page = taille de page. */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'game'   => 'nullable|string|exists:games,slug',
            'result' => 'nullable|in:win,loss',
            'period' => 'nullable|in:7,30',
            'page'     => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:20',
        ]);
        $userId = $request->user()->id;

        $page = $this->results($userId, $filters['game'] ?? null)
            ->with('game:id,name,slug')
            ->when(($filters['result'] ?? null) === 'win', fn (Builder $q) => $q->where('is_winner', true))
            ->when(($filters['result'] ?? null) === 'loss', fn (Builder $q) => $q->where('is_winner', false))
            ->when($filters['period'] ?? null, fn (Builder $q, $days) => $q->where('finished_at', '>=', now()->subDays((int) $days)))
            ->orderByDesc('finished_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? self::PER_PAGE));

        $roomIds = $page->getCollection()->pluck('room_id');
        // bilans des parties de la page (absents pour les parties jouées avant leur arrivée)
        $durations = GameSummary::whereIn('room_id', $roomIds)->get(['room_id', 'data'])
            ->mapWithKeys(fn (GameSummary $s) => [$s->room_id => $s->data['durationSec'] ?? null]);
        $opponents = GameResult::query()
            ->join('users', 'users.id', '=', 'game_results.user_id')
            ->whereIn('game_results.room_id', $roomIds)
            ->where('game_results.user_id', '!=', $userId)
            ->orderBy('game_results.rank')
            ->get(['game_results.room_id', 'users.firstname as name', 'game_results.rank', 'game_results.is_winner'])
            ->groupBy('room_id');

        return response()->json([
            'data' => $page->getCollection()->map(fn (GameResult $r) => [
                'roomId'      => $r->room_id,
                'game'        => $r->game->name,
                'slug'        => $r->game->slug,
                'finishedAt'  => $r->finished_at->toIso8601String(),
                'rank'        => $r->rank,
                'players'     => $r->players,
                'won'         => $r->is_winner,
                'score'       => $r->score,
                'hasSummary'  => $durations->has($r->room_id),
                'durationSec' => $durations[$r->room_id] ?? null,
                'opponents'   => ($opponents[$r->room_id] ?? collect())->map(fn ($o) => [
                    'name' => $o->name,
                    'rank' => (int) $o->rank,
                    'won'  => (bool) $o->is_winner,
                ])->values(),
            ])->values(),
            'page'     => $page->currentPage(),
            'lastPage' => $page->lastPage(),
            'total'    => $page->total(),
            // jeux auxquels le joueur a déjà joué (filtre)
            'games'    => PlayerStat::with('game:id,name,slug')->where('user_id', $userId)->get()
                ->map(fn (PlayerStat $s) => ['slug' => $s->game->slug, 'name' => $s->game->name])
                ->sortBy('name')->values(),
        ]);
    }

    /** Aperçu : répartition des places, forme récente, séries et chiffres clés du jeu choisi. */
    public function overview(Request $request)
    {
        $filters = $request->validate(['game' => 'nullable|string|exists:games,slug']);
        $userId  = $request->user()->id;
        $slug    = $filters['game'] ?? null;

        $stats  = PlayerStat::with('game:id,slug')->where('user_id', $userId)
            ->when($slug, fn (Builder $q) => $q->whereHas('game', fn (Builder $g) => $g->where('slug', $slug)))
            ->get();
        $played = (int) $stats->sum('played');
        $wins   = (int) $stats->sum('wins');

        $places = $this->results($userId, $slug)
            ->selectRaw('`rank`, COUNT(*) as total')->groupBy('rank')->orderBy('rank')
            ->pluck('total', 'rank');

        $latest = $this->results($userId, $slug)->with('game:id,name')
            ->orderByDesc('finished_at')->orderByDesc('id')->limit(self::FORM)->get();

        $highlights = [];
        if ($slug && ($class = config("games.stats.{$slug}")) && $stats->isNotEmpty()) {
            /** @var GameStats $gameStats */
            $gameStats  = app($class);
            $highlights = $gameStats->highlights($stats->first());
        }

        return response()->json([
            'played'        => $played,
            'wins'          => $wins,
            'winRate'       => $played ? (int) round($wins * 100 / $played) : 0,
            'places'        => $places->map(fn ($n, $rank) => ['rank' => (int) $rank, 'count' => (int) $n])->values(),
            // de la plus ancienne à la plus récente
            'form'          => $latest->reverse()->map(fn (GameResult $r) => [
                'won'        => $r->is_winner,
                'rank'       => $r->rank,
                'players'    => $r->players,
                'game'       => $r->game->name,
                'finishedAt' => $r->finished_at->toIso8601String(),
            ])->values(),
            'currentStreak' => $slug ? (int) $stats->sum('current_streak') : $this->currentStreak($userId),
            'bestStreak'    => (int) $stats->max('best_streak'),
            'highlights'    => $highlights,
        ]);
    }

    private function results(int $userId, ?string $slug): Builder
    {
        return GameResult::query()->where('user_id', $userId)
            ->when($slug, fn (Builder $q) => $q->where('game_id', Game::where('slug', $slug)->value('id')));
    }

    /** Victoires d'affilée en cours, tous jeux confondus. */
    private function currentStreak(int $userId): int
    {
        $streak = 0;
        GameResult::where('user_id', $userId)->orderByDesc('finished_at')->orderByDesc('id')
            ->limit(500)->pluck('is_winner')
            ->each(function ($won) use (&$streak) {
                if (!$won) return false;
                $streak++;
            });

        return $streak;
    }
}
