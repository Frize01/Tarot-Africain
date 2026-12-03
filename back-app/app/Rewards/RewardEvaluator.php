<?php

namespace App\Rewards;

use App\Game\Support\GameSummaries;
use App\Models\Achievement as AchievementRecord;
use App\Models\GameResult;
use App\Models\Title as TitleRecord;
use DateTimeInterface;

/**
 * Fin de partie : attribue à chaque joueur inscrit de la partie (pas aux invités) les succès
 * (et leurs titres) et les titres seuls dont il remplit la condition.
 * Appelé par GameResults::record après la mise à jour de player_stats, et par stats:rebuild.
 */
class RewardEvaluator
{
    public function __construct(
        private readonly RewardCatalog $catalog,
        private readonly TitleService $titles,
        private readonly GameSummaries $summaries,
    ) {}

    /**
     * @param DateTimeInterface|null $at date d'obtention (stats:rebuild : date de la partie)
     * @return array<string, string[]> userId => codes obtenus (succès et titres seuls)
     */
    public function evaluateGame(string $roomId, ?DateTimeInterface $at = null): array
    {
        $this->catalog->ensureSynced();
        $at           ??= now();
        $summary      = $this->summaries->get($roomId);
        $achievements = AchievementRecord::pluck('id', 'code');
        $titles       = TitleRecord::get()->keyBy('code');
        $awarded      = [];

        $results = GameResult::with('game:id,slug', 'user')->where('room_id', $roomId)->get();
        foreach ($results as $r) {
            $user = $r->user;
            if (!$user || $user->is_guest) {
                continue; // succès et titres réservés aux joueurs inscrits
            }
            $earned       = $user->achievements()->pluck('achievements.code')->flip();
            $earnedTitles = $user->titles()->pluck('titles.code')->flip();
            $stats        = PlayerStatsView::forUser($user->id);
            $game         = new FinishedGame(
                game: $r->game->slug,
                rank: $r->rank,
                isWinner: $r->is_winner,
                players: $r->players,
                score: $r->score,
                summary: $summary,
                me: collect($summary['players'] ?? [])->first(fn ($p) => (string) $p['id'] === (string) $user->id),
            );

            foreach ($this->catalog->achievements() as $a) {
                if (isset($earned[$a->code]) || !$a->isMetBy($stats, $game)) {
                    continue;
                }
                $user->achievements()->attach($achievements[$a->code], ['room_id' => $roomId, 'earned_at' => $at]);
                if ($title = $a->getTitle()) {
                    $this->titles->grant($user, $titles[$title->code], $roomId, $at);
                }
                $awarded[(string) $user->id][] = $a->code;
            }

            // titres seuls avec une condition (ceux des succès sont attribués ci-dessus, les autres à la main)
            foreach ($this->catalog->titles() as $t) {
                if (!$t->unlockedBy() && !isset($earnedTitles[$t->code]) && $t->isMetBy($stats, $game)) {
                    $this->titles->grant($user, $titles[$t->code], $roomId, $at);
                    $awarded[(string) $user->id][] = $t->code;
                }
            }
        }

        return $awarded;
    }
}
