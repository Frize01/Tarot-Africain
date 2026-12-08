<?php

namespace App\Game\Support;

use App\Gold\PlayGold;
use App\Rewards\RewardEvaluator;
use App\Models\{GameResult, Room};
use DateTimeInterface;
use Illuminate\Support\Facades\{DB, Log};

/**
 * Fin de partie, commun à tous les jeux. Chaque moteur l'appelle une fois avec son classement
 * et son bilan ; on enregistre alors, une seule fois :
 *  - le résultat de chaque joueur (game_results : historique, « Mon compte ») ;
 *  - le bilan de la partie (game_summaries : écran de fin) ;
 *  - les compteurs de chaque joueur (player_stats : stats, classements, succès) ;
 *  - les succès et titres obtenus ;
 *  - les pièces d'or gagnées au temps de jeu (App\Gold\PlayGold).
 */
class GameResults
{
    public function __construct(
        private readonly GameSummaries $summaries,
        private readonly PlayerStats $stats,
        private readonly RewardEvaluator $rewards,
        private readonly PlayGold $gold,
    ) {}

    /**
     * @param array<int, array{userId: string, rank: int, isWinner: bool, score?: int|null}> $rankings
     *        un élément par joueur ; même rang = ex aequo
     * @param array|null $summary bilan propre au jeu ; $summary['players'][] = ['id' => …, 'counters' => [clé => n]]
     *        alimente les cumuls de player_stats
     */
    public function record(string $roomId, array $rankings, ?array $summary = null): void
    {
        $room = Room::withTrashed()->findOrFail($roomId);
        $now  = now();

        $recorded = DB::transaction(function () use ($room, $roomId, $rankings, $summary, $now) {
            // une partie n'est enregistrée qu'une fois (les compteurs ne doivent pas être comptés deux fois)
            if (GameResult::where('room_id', $roomId)->lockForUpdate()->exists()) {
                return false;
            }

            GameResult::insert(array_map(fn ($r) => [
                'room_id'     => $roomId,
                'game_id'     => $room->game_id,
                'user_id'     => (int) $r['userId'],
                'rank'        => $r['rank'],
                'players'     => count($rankings),
                'is_winner'   => $r['isWinner'],
                'score'       => $r['score'] ?? null,
                'finished_at' => $now,
            ], $rankings));

            if ($summary !== null) {
                $this->summaries->record($roomId, $summary);
            }
            $this->applyStats($room->game_id, $rankings, $summary, $now);

            return true;
        });

        if ($recorded) {
            // un succès qui échoue ne doit jamais empêcher la fin de partie
            try {
                $this->rewards->evaluateGame($roomId, $now);
            } catch (\Throwable $e) {
                Log::error('Succès non évalués', ['room' => $roomId, 'error' => $e->getMessage()]);
            }
            // pièces d'or au temps de jeu : même principe, la fin de partie passe avant
            try {
                $this->gold->award($roomId);
            } catch (\Throwable $e) {
                Log::error('Pièces non créditées', ['room' => $roomId, 'error' => $e->getMessage()]);
            }
        }
    }

    /** Met à jour player_stats pour chaque joueur de la partie (aussi utilisé par stats:rebuild). */
    public function applyStats(int $gameId, array $rankings, ?array $summary, DateTimeInterface $at): void
    {
        $counters = collect($summary['players'] ?? [])->mapWithKeys(fn ($p) => [(string) $p['id'] => $p['counters'] ?? []]);

        foreach ($rankings as $r) {
            $this->stats->apply((int) $r['userId'], $gameId, (bool) $r['isWinner'], $counters[(string) $r['userId']] ?? [], $at);
        }
    }

    /**
     * Rang « compétition » à partir d'une clé de tri (plus grand = meilleur) : 1, 1, 3…
     *
     * @param array<string, int|float|array> $keys userId => clé (tableaux comparés élément par élément)
     * @return array<string, int> userId => rang
     */
    public static function ranks(array $keys): array
    {
        $ranks = [];
        foreach ($keys as $id => $key) {
            $better = count(array_filter($keys, fn ($other) => $other > $key));
            $ranks[$id] = 1 + $better;
        }

        return $ranks;
    }
}
