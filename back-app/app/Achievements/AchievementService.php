<?php

namespace App\Achievements;

use App\Game\Support\GameSummaries;
use App\Models\{Achievement, Game, GameResult, Title, User};
use DateTimeInterface;
use Illuminate\Support\Facades\{Cache, DB};

/**
 * Succès et titres, communs à tous les jeux.
 *  - Catalogue : GeneralAchievements + un AchievementSet par jeu (config('games.achievements')),
 *    recopié automatiquement en base (tables achievements / titles) dès qu'il change.
 *  - Attribution : à chaque fin de partie (GameResults::record), pour les joueurs inscrits (pas les invités).
 */
class AchievementService
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $catalog = null;

    public function __construct(private readonly GameSummaries $summaries) {}

    /** Tous les succès du code, avec 'game' (slug, null = commun) et 'sort'. */
    public function catalog(): array
    {
        if ($this->catalog !== null) {
            return $this->catalog;
        }

        $sets = ['' => GeneralAchievements::class] + (array) config('games.achievements', []);
        $out  = [];
        foreach ($sets as $slug => $class) {
            foreach (app($class)->definitions() as $def) {
                $out[] = $def + ['game' => $slug ?: null, 'hidden' => false, 'goal' => null, 'title' => null, 'sort' => count($out)];
            }
        }

        return $this->catalog = $out;
    }

    /** Recopie le catalogue en base s'il a changé depuis la dernière fois (libellés, icônes, objectifs, titres). */
    public function ensureSynced(): void
    {
        $fields = ['code', 'game', 'label', 'description', 'icon', 'hidden', 'goal', 'title', 'sort'];
        $hash   = md5(json_encode([
            array_map(fn ($d) => array_intersect_key($d, array_flip($fields)), $this->catalog()),
            Game::pluck('id', 'slug'), // un jeu ajouté après coup : ses succès sont rattachés à son id
        ]));
        if (Cache::get('achievements:catalog') === $hash && Achievement::exists()) {
            return;
        }
        $this->sync();
        Cache::forever('achievements:catalog', $hash);
    }

    public function sync(): void
    {
        $gameIds = Game::pluck('id', 'slug');

        DB::transaction(function () use ($gameIds) {
            foreach ($this->catalog() as $d) {
                $gameId      = $d['game'] ? ($gameIds[$d['game']] ?? null) : null;
                $achievement = Achievement::updateOrCreate(['code' => $d['code']], [
                    'game_id'     => $gameId,
                    'label'       => $d['label'],
                    'description' => $d['description'],
                    'icon'        => $d['icon'] ?? null,
                    'hidden'      => (bool) $d['hidden'],
                    'goal'        => $d['goal'],
                    'sort'        => $d['sort'],
                ]);
                if ($d['title']) {
                    Title::updateOrCreate(['code' => $d['code']], [
                        'game_id'        => $gameId,
                        'label'          => $d['title'],
                        'achievement_id' => $achievement->id,
                        'sort'           => $d['sort'],
                    ]);
                }
            }
        });
    }

    /**
     * Fin de partie : attribue les succès (et leurs titres) obtenus par chaque joueur inscrit de la partie.
     * À appeler après la mise à jour de player_stats. $at = date d'obtention (rejeu de l'historique).
     *
     * @return array<string, string[]> userId => codes obtenus
     */
    public function evaluateGame(string $roomId, ?DateTimeInterface $at = null): array
    {
        $this->ensureSynced();
        $at      ??= now();
        $results = GameResult::with('game:id,slug', 'user:id,is_guest')->where('room_id', $roomId)->get();
        $summary = $this->summaries->get($roomId);
        $ids     = Achievement::pluck('id', 'code');
        $awarded = [];

        foreach ($results as $r) {
            if (!$r->user || $r->user->is_guest) {
                continue; // succès réservés aux joueurs inscrits
            }
            $earned = DB::table('user_achievements')->where('user_id', $r->user_id)
                ->join('achievements', 'achievements.id', '=', 'user_achievements.achievement_id')
                ->pluck('achievements.code')->flip();
            $stats = PlayerStatsView::forUser($r->user_id);
            $game  = new FinishedGame(
                game: $r->game->slug,
                rank: $r->rank,
                isWinner: $r->is_winner,
                players: $r->players,
                score: $r->score,
                summary: $summary,
                me: collect($summary['players'] ?? [])->first(fn ($p) => (string) $p['id'] === (string) $r->user_id),
            );

            foreach ($this->catalog() as $d) {
                if (isset($earned[$d['code']]) || !isset($ids[$d['code']])) {
                    continue;
                }
                $ok = isset($d['progress'])
                    ? ($d['progress'])($stats) >= $d['goal']
                    : isset($d['check']) && ($d['game'] === null || $d['game'] === $game->game) && ($d['check'])($game);
                if ($ok) {
                    $this->award($r->user_id, $d['code'], $ids[$d['code']], $roomId, $at);
                    $awarded[(string) $r->user_id][] = $d['code'];
                }
            }
        }

        return $awarded;
    }

    private function award(int $userId, string $code, int $achievementId, ?string $roomId, DateTimeInterface $at): void
    {
        DB::table('user_achievements')->insertOrIgnore([
            'achievement_id' => $achievementId, 'user_id' => $userId, 'room_id' => $roomId, 'earned_at' => $at,
        ]);
        $titleId = Title::where('code', $code)->value('id');
        if ($titleId) {
            DB::table('user_titles')->insertOrIgnore(['title_id' => $titleId, 'user_id' => $userId, 'earned_at' => $at]);
        }
    }

    /** Succès (avec progression) et titres d'un joueur, pour « Mon compte ». */
    public function forUser(User $user): array
    {
        $this->ensureSynced();
        $stats  = PlayerStatsView::forUser($user->id);
        $byCode = collect($this->catalog())->keyBy('code');
        $earned = DB::table('user_achievements')->where('user_id', $user->id)->pluck('earned_at', 'achievement_id');
        $titles = DB::table('user_titles')->where('user_id', $user->id)->pluck('earned_at', 'title_id');

        $achievements = Achievement::with('game:id,slug,name')->orderBy('sort')->get()
            ->filter(fn (Achievement $a) => $byCode->has($a->code)) // retiré du code : plus affiché
            ->map(function (Achievement $a) use ($earned, $stats, $byCode) {
                $def    = $byCode[$a->code];
                $got    = $earned[$a->id] ?? null;
                $secret = $a->hidden && !$got;

                return [
                    'code'        => $a->code,
                    'label'       => $secret ? 'Succès secret' : $a->label,
                    'description' => $secret ? 'À toi de le découvrir…' : $a->description,
                    'icon'        => $secret ? '❔' : $a->icon,
                    'hidden'      => $a->hidden,
                    'game'        => $a->game ? ['slug' => $a->game->slug, 'name' => $a->game->name] : null,
                    'earnedAt'    => $got ? \Illuminate\Support\Carbon::parse($got)->toIso8601String() : null,
                    'progress'    => isset($def['progress']) && !$got
                        ? ['current' => min($a->goal, ($def['progress'])($stats)), 'goal' => $a->goal]
                        : null,
                ];
            })->values();

        return [
            'achievements'  => $achievements,
            'titles'        => Title::with('achievement:id,label,hidden')->orderBy('sort')->get()
                ->filter(fn (Title $t) => $byCode->has($t->code))
                ->map(fn (Title $t) => [
                    'id'     => $t->id,
                    'label'  => isset($titles[$t->id]) || !$t->achievement?->hidden ? $t->label : '???',
                    'earned' => isset($titles[$t->id]),
                    'from'   => $t->achievement && (isset($titles[$t->id]) || !$t->achievement->hidden) ? $t->achievement->label : null,
                ])->values(),
            'activeTitleId' => $user->active_title_id,
        ];
    }

    /** Succès obtenus par un joueur pendant une partie (écran de fin). */
    public function unlockedIn(string $roomId, int $userId): array
    {
        return DB::table('user_achievements')
            ->join('achievements', 'achievements.id', '=', 'user_achievements.achievement_id')
            ->leftJoin('titles', 'titles.achievement_id', '=', 'achievements.id')
            ->where('user_achievements.room_id', $roomId)->where('user_achievements.user_id', $userId)
            ->orderBy('achievements.sort')
            ->get(['achievements.code', 'achievements.label', 'achievements.description', 'achievements.icon', 'titles.label as title'])
            ->map(fn ($a) => (array) $a)->all();
    }

    /** Choisit le titre affiché (parmi les titres obtenus) ; null = aucun. */
    public function setActiveTitle(User $user, ?int $titleId): void
    {
        abort_if(
            $titleId !== null && !DB::table('user_titles')->where('user_id', $user->id)->where('title_id', $titleId)->exists(),
            403,
            "Tu n'as pas encore obtenu ce titre.",
        );
        $user->forceFill(['active_title_id' => $titleId])->save();
    }
}
