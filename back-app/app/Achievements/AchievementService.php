<?php

namespace App\Achievements;

use App\Game\Support\GameSummaries;
use App\Models\{Achievement, Game, GameResult, Title, User};
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, DB};
use LogicException;

/**
 * Succès et titres, communs à tous les jeux.
 *  - Catalogue : GeneralAchievements + un AchievementSet par jeu (config('games.achievements')),
 *    recopié automatiquement en base (tables achievements / titles) dès qu'il change.
 *  - Titres : débloqués par un succès ('title' d'un succès), ou titres seuls (AchievementSet::titles()) :
 *    obtenus par leur propre condition, ou attribués à la main (commande titles:grant).
 *  - Attribution : à chaque fin de partie (GameResults::record), pour les joueurs inscrits (pas les invités).
 */
class AchievementService
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $catalog = null;

    /** @var array<int, array<string, mixed>>|null */
    private ?array $titleCatalog = null;

    public function __construct(private readonly GameSummaries $summaries) {}

    /** Tous les succès du code, avec 'game' (slug, null = commun) et 'sort'. */
    public function catalog(): array
    {
        $this->loadCatalogs();

        return $this->catalog;
    }

    /** Titres seuls (sans succès), avec 'game' et 'sort'. */
    public function titleCatalog(): array
    {
        $this->loadCatalogs();

        return $this->titleCatalog;
    }

    private function loadCatalogs(): void
    {
        if ($this->catalog !== null) {
            return;
        }

        $sets   = ['' => GeneralAchievements::class] + (array) config('games.achievements', []);
        $out    = [];
        $titles = [];
        foreach ($sets as $slug => $class) {
            $set = app($class);
            foreach ($set->definitions() as $def) {
                $out[] = $def + ['game' => $slug ?: null, 'hidden' => false, 'goal' => null, 'title' => null, 'sort' => count($out)];
            }
            foreach ($set->titles() as $def) {
                // après les titres des succès, dans l'ordre de déclaration
                $titles[] = $def + ['game' => $slug ?: null, 'hidden' => false, 'goal' => null, 'description' => null, 'sort' => 1000 + count($titles)];
            }
        }

        // un titre seul et un titre de succès partagent la table titles (clé : code)
        $clash = array_intersect(array_column($titles, 'code'), array_column(array_filter($out, fn ($d) => $d['title']), 'code'));
        if ($clash) {
            throw new LogicException('Code de titre déjà utilisé par un succès : ' . implode(', ', $clash));
        }

        $this->catalog      = $out;
        $this->titleCatalog = $titles;
    }

    /** Recopie le catalogue en base s'il a changé depuis la dernière fois (libellés, icônes, objectifs, titres). */
    public function ensureSynced(): void
    {
        $fields = ['code', 'game', 'label', 'description', 'icon', 'hidden', 'goal', 'title', 'sort'];
        $pick   = fn (array $defs) => array_map(fn ($d) => array_intersect_key($d, array_flip($fields)), $defs);
        $hash   = md5(json_encode([
            $pick($this->catalog()),
            $pick($this->titleCatalog()),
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
        $gameId  = fn (array $d) => $d['game'] ? ($gameIds[$d['game']] ?? null) : null;

        // titre modifié depuis l'administration : son texte n'est plus repris du code
        $edited = Title::whereNotNull('edited_at')->pluck('code')->flip();
        $text   = fn (string $code, array $fields) => isset($edited[$code]) ? [] : $fields;

        DB::transaction(function () use ($gameId, $text) {
            foreach ($this->catalog() as $d) {
                $achievement = Achievement::updateOrCreate(['code' => $d['code']], [
                    'game_id'     => $gameId($d),
                    'label'       => $d['label'],
                    'description' => $d['description'],
                    'icon'        => $d['icon'] ?? null,
                    'hidden'      => (bool) $d['hidden'],
                    'goal'        => $d['goal'],
                    'sort'        => $d['sort'],
                ]);
                if ($d['title']) {
                    Title::updateOrCreate(['code' => $d['code']], [
                        'game_id'        => $gameId($d),
                        'achievement_id' => $achievement->id,
                        'sort'           => $d['sort'],
                    ] + $text($d['code'], ['label' => $d['title'], 'description' => null, 'hidden' => false]));
                }
            }
            foreach ($this->titleCatalog() as $d) {
                Title::updateOrCreate(['code' => $d['code']], [
                    'game_id'        => $gameId($d),
                    'achievement_id' => null,
                    'sort'           => $d['sort'],
                ] + $text($d['code'], ['label' => $d['label'], 'description' => $d['description'], 'hidden' => (bool) $d['hidden']]));
            }
        });
    }

    /** Condition d'un succès / titre remplie ? (objectif chiffré, ou condition sur la partie terminée) */
    private function met(array $def, PlayerStatsView $stats, ?FinishedGame $game): bool
    {
        if (isset($def['progress'])) {
            return ($def['progress'])($stats) >= $def['goal'];
        }

        return isset($def['check']) && $game !== null
            && ($def['game'] === null || $def['game'] === $game->game)
            && ($def['check'])($game);
    }

    /**
     * Fin de partie : attribue les succès (et leurs titres) et les titres seuls obtenus par chaque joueur
     * inscrit de la partie. À appeler après la mise à jour de player_stats. $at = date d'obtention (rejeu).
     *
     * @return array<string, string[]> userId => codes obtenus (succès et titres seuls)
     */
    public function evaluateGame(string $roomId, ?DateTimeInterface $at = null): array
    {
        $this->ensureSynced();
        $at        ??= now();
        $results   = GameResult::with('game:id,slug', 'user:id,is_guest')->where('room_id', $roomId)->get();
        $summary   = $this->summaries->get($roomId);
        $ids       = Achievement::pluck('id', 'code');
        $titleIds  = Title::pluck('id', 'code');
        $awarded   = [];

        foreach ($results as $r) {
            if (!$r->user || $r->user->is_guest) {
                continue; // succès et titres réservés aux joueurs inscrits
            }
            $earned = DB::table('user_achievements')->where('user_id', $r->user_id)
                ->join('achievements', 'achievements.id', '=', 'user_achievements.achievement_id')
                ->pluck('achievements.code')->flip();
            $earnedTitles = DB::table('user_titles')->where('user_id', $r->user_id)
                ->join('titles', 'titles.id', '=', 'user_titles.title_id')
                ->pluck('titles.code')->flip();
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
                if (!isset($earned[$d['code']]) && isset($ids[$d['code']]) && $this->met($d, $stats, $game)) {
                    $this->award($r->user_id, $ids[$d['code']], $titleIds[$d['code']] ?? null, $roomId, $at);
                    $awarded[(string) $r->user_id][] = $d['code'];
                }
            }
            // titres seuls avec une condition (sans condition : attribués à la main)
            foreach ($this->titleCatalog() as $d) {
                if (!isset($earnedTitles[$d['code']]) && isset($titleIds[$d['code']]) && $this->met($d, $stats, $game)) {
                    $this->grantTitle($r->user_id, $titleIds[$d['code']], $roomId, $at);
                    $awarded[(string) $r->user_id][] = $d['code'];
                }
            }
        }

        return $awarded;
    }

    private function award(int $userId, int $achievementId, ?int $titleId, ?string $roomId, DateTimeInterface $at): void
    {
        DB::table('user_achievements')->insertOrIgnore([
            'achievement_id' => $achievementId, 'user_id' => $userId, 'room_id' => $roomId, 'earned_at' => $at,
        ]);
        if ($titleId) {
            $this->grantTitle($userId, $titleId, $roomId, $at);
        }
    }

    private function grantTitle(int $userId, int $titleId, ?string $roomId, DateTimeInterface $at): void
    {
        DB::table('user_titles')->insertOrIgnore(['title_id' => $titleId, 'user_id' => $userId, 'room_id' => $roomId, 'earned_at' => $at]);
    }

    /** Attribue un titre à la main (commande titles:grant, administration). false s'il l'avait déjà. */
    public function grantTitleTo(User $user, Title $title): bool
    {
        return DB::table('user_titles')->insertOrIgnore([
            'title_id' => $title->id, 'user_id' => $user->id, 'room_id' => null, 'earned_at' => now(),
        ]) > 0;
    }

    /** Retire un titre ; s'il était affiché, le joueur n'a plus de titre. false s'il ne l'avait pas. */
    public function revokeTitleFrom(User $user, Title $title): bool
    {
        if ($user->active_title_id === $title->id) {
            $user->forceFill(['active_title_id' => null])->save();
        }

        return DB::table('user_titles')->where('user_id', $user->id)->where('title_id', $title->id)->delete() > 0;
    }

    public function grantTitleByCode(User $user, string $code): bool
    {
        $this->ensureSynced();

        return $this->grantTitleTo($user, Title::where('code', $code)->first() ?? throw new LogicException("Titre inconnu : {$code}"));
    }

    public function revokeTitleByCode(User $user, string $code): bool
    {
        return $this->revokeTitleFrom($user, Title::where('code', $code)->first() ?? throw new LogicException("Titre inconnu : {$code}"));
    }

    /** Remet le texte d'un titre modifié depuis l'administration à celui du code. */
    public function resetTitleText(Title $title): void
    {
        $title->forceFill(['edited_at' => null])->save();
        $this->sync();
    }

    /** Succès (avec progression) et titres d'un joueur, pour « Mon compte ». */
    public function forUser(User $user): array
    {
        $this->ensureSynced();
        $stats      = PlayerStatsView::forUser($user->id);
        $byCode     = collect($this->catalog())->keyBy('code');
        $titleCodes = collect($this->titleCatalog())->keyBy('code');
        $earned     = DB::table('user_achievements')->where('user_id', $user->id)->pluck('earned_at', 'achievement_id');
        $titles     = DB::table('user_titles')->where('user_id', $user->id)->pluck('earned_at', 'title_id');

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
                    'earnedAt'    => $got ? Carbon::parse($got)->toIso8601String() : null,
                    'progress'    => isset($def['progress']) && !$got
                        ? ['current' => min($a->goal, ($def['progress'])($stats)), 'goal' => $a->goal]
                        : null,
                ];
            })->values();

        return [
            'achievements'  => $achievements,
            'titles'        => Title::with('achievement:id,label,hidden')->orderBy('sort')->get()
                // titre d'un succès retiré du code : plus affiché (sauf s'il a été obtenu : on le garde)
                ->filter(fn (Title $t) => isset($titles[$t->id]) || $t->custom || $byCode->has($t->code) || $titleCodes->has($t->code))
                ->map(function (Title $t) use ($titles) {
                    $got    = isset($titles[$t->id]);
                    $secret = !$got && ($t->hidden || $t->achievement?->hidden);

                    return [
                        'id'     => $t->id,
                        'label'  => $secret ? '???' : $t->label,
                        'earned' => $got,
                        // comment l'obtenir (affiché tant qu'il n'est pas obtenu)
                        'hint'   => match (true) {
                            $secret              => 'Titre secret',
                            $t->achievement_id   => "Succès « {$t->achievement->label} »",
                            default              => $t->description,
                        },
                    ];
                })->values(),
            'activeTitleId' => $user->active_title_id,
        ];
    }

    /** Succès et titres seuls obtenus par un joueur pendant une partie (écran de fin). */
    public function unlockedIn(string $roomId, int $userId): array
    {
        $achievements = DB::table('user_achievements')
            ->join('achievements', 'achievements.id', '=', 'user_achievements.achievement_id')
            ->leftJoin('titles', 'titles.achievement_id', '=', 'achievements.id')
            ->where('user_achievements.room_id', $roomId)->where('user_achievements.user_id', $userId)
            ->orderBy('achievements.sort')
            ->get(['achievements.code', 'achievements.label', 'achievements.description', 'achievements.icon', 'titles.label as title'])
            ->map(fn ($a) => (array) $a);

        $titles = DB::table('user_titles')
            ->join('titles', 'titles.id', '=', 'user_titles.title_id')
            ->whereNull('titles.achievement_id')
            ->where('user_titles.room_id', $roomId)->where('user_titles.user_id', $userId)
            ->orderBy('titles.sort')
            ->get(['titles.code', 'titles.label', 'titles.description'])
            ->map(fn ($t) => [
                'code' => $t->code, 'label' => 'Nouveau titre', 'description' => $t->description ?? '',
                'icon' => '🎖️', 'title' => $t->label,
            ]);

        return $achievements->concat($titles)->values()->all();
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
