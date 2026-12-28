<?php

namespace App\Games\LeTonneau;

use App\Game\Contracts\GameEngine;
use App\Game\Events\{GameOver, GamePaused, PlayerAbandoned, PlayerPresenceChanged};
use App\Game\Support\{GameLock, GameResults, GameStateStore, PlayTime, Presence, RoomPlayers, TurnTimer};
use App\Games\LeTonneau\Events\{KegExploded, KegRoundStarted, PlayerChose};
use App\Games\LeTonneau\Jobs\RevealTimeout;
use App\Models\{GameLog, Room};
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Règles du « Tonneau » (2 à 6 joueurs).
 *
 * Une manche : le tonneau de poudre est devant un joueur (tiré au hasard à la 1re manche, puis là où il
 * a explosé, ou le suivant à gauche si ce joueur vient d'être éliminé). Tous les joueurs encore
 * en jeu choisissent EN SECRET et EN MÊME TEMPS 0 ou +1. Quand tout le monde a choisi (ou à la fin
 * du temps : l'IA choisit pour les retardataires), les choix sont révélés et additionnés : le tonneau
 * avance d'autant de crans vers la gauche (ordre des sièges, éliminés sautés) et explose devant le
 * joueur où il s'arrête, qui perd une vie. À 0 vie : éliminé. Dernier en vie = vainqueur.
 *
 * Phases : 'choosing' (minuteur commun, partagé par tous) → 'reveal' (animation, RevealTimeout) → …
 * L'infrastructure commune (état, verrou, minuteur, présence, résultats) vient de App\Game\Support.
 */
class LeTonneauEngine implements GameEngine
{
    private const TURN_PHASES = ['choosing'];

    public function __construct(
        private readonly GameStateStore $store,
        private readonly GameLock $lock,
        private readonly TurnTimer $timer,
        private readonly Presence $presence,
        private readonly GameResults $results,
        private readonly TonneauBot $bot,
        private readonly PlayTime $playTime,
    ) {}

    // =========================================================================
    // Helpers
    // =========================================================================

    /** Joueurs encore en jeu, dans l'ordre des sièges. */
    private function alivePlayers(array $players, array $state): array
    {
        return collect($players)->reject(fn ($p) => !empty($state['out'][$p['id']]))->values()->all();
    }

    private function seatOf(array $players, string $playerId): int
    {
        return (int) collect($players)->search(fn ($p) => $p['id'] === $playerId);
    }

    private function isPaused(?array $state): bool
    {
        return !empty($state['paused']);
    }

    private function log(string $roomId, string $playerId, string $action, array $data = []): void
    {
        GameLog::record($roomId, $playerId, $action, $data);
    }

    /** Joueur devant qui part le tonneau : celui de la manche, ou le suivant en jeu s'il a abandonné. */
    private function kegStart(array $players, array $state): string
    {
        $alive = $this->alivePlayers($players, $state);
        $kegId = $state['kegPlayerId'];
        if (collect($alive)->contains(fn ($p) => $p['id'] === $kegId)) {
            return $kegId;
        }
        $n    = count($players);
        $seat = $this->seatOf($players, $kegId);
        for ($i = 1; $i <= $n; $i++) {
            $p = $players[($seat + $i) % $n];
            if (empty($state['out'][$p['id']])) {
                return $p['id'];
            }
        }

        return $alive[0]['id'] ?? $kegId;
    }

    /** Crans entre le tonneau et `$playerId` (parmi les joueurs en jeu). */
    private function distance(array $players, array $state, string $playerId): int
    {
        $ids  = array_column($this->alivePlayers($players, $state), 'id');
        $from = array_search($this->kegStart($players, $state), $ids, true);
        $to   = array_search($playerId, $ids, true);

        return ($to - $from + count($ids)) % max(1, count($ids));
    }

    /** Durées de la révélation (ms) : calcul (selon le nombre de joueurs en jeu), une place, explosion. */
    private function revealTimings(int $alive, int $steps): array
    {
        $perPlayer = (int) round(config('le_tonneau.reveal_calc_per_player_seconds', 0.4) * 1000);
        $calc      = (int) round(config('le_tonneau.reveal_calc_base_seconds', 1.6) * 1000) + $alive * $perPlayer;
        $step      = (int) round(config('le_tonneau.reveal_step_seconds', 0.9) * 1000);
        $boom      = (int) round(config('le_tonneau.reveal_boom_seconds', 2.5) * 1000);

        return ['calcMs' => $calc, 'perPlayerMs' => $perPlayer, 'stepMs' => $step, 'durationMs' => $calc + $steps * $step + $boom];
    }

    // =========================================================================
    // playerView
    // =========================================================================

    public function playerView(string $roomId, string $playerId): ?array
    {
        if (!$this->store->exists($roomId)) {
            return null;
        }
        $room    = Room::with('players')->findOrFail($roomId);
        $players = RoomPlayers::ordered($room);
        $state   = $this->store->get($roomId);

        return [
            'phase'         => $state['phase'],
            'round'         => $state['round'],
            'playerIds'     => array_column($players, 'id'),
            'lives'         => (object) ($state['lives'] ?? []),
            'out'           => (object) ($state['out'] ?? []),
            'startLives'    => $state['startLives'],
            'kegPlayerId'   => $state['kegPlayerId'],
            // choix secrets : on ne dit que QUI a choisi, et sa propre valeur
            'chosen'        => array_map('strval', array_keys($state['choices'] ?? [])),
            'myChoice'      => $state['choices'][$playerId] ?? null,
            'reveal'        => ($state['phase'] ?? null) === 'reveal' && !empty($state['reveal']) ? self::revealPayload($state['reveal']) : null,
            'turnStartsAt'  => $state['turnStartsAt'] ?? null,
            'turnDeadline'  => $state['turnDeadline'] ?? null,
            'serverNow'     => now()->getTimestampMs(),
            'stopRequested' => !empty($state['stopRequested']),
            'pausedAt'      => $state['paused']['at'] ?? null,
        ];
    }

    // =========================================================================
    // start / manches
    // =========================================================================

    public function start(string $roomId): void
    {
        $this->lock->run($roomId, function () use ($roomId) {
            $room    = Room::with('players', 'game')->findOrFail($roomId);
            $players = RoomPlayers::ordered($room);
            $n       = count($players);

            if ($room->status->value === 'finished') {
                abort(409, 'La partie est terminée.');
            }
            if ($this->store->exists($roomId)) {
                abort(409, 'La partie est déjà en cours.');
            }
            if ($n < 2 || $n > 6) {
                abort(422, "Nombre de joueurs non supporté ({$n}). Il faut entre 2 et 6 joueurs.");
            }

            $lives = (int) ($room->gameSettings()['lives'] ?? config('le_tonneau.lives', 3));
            $state = [
                'phase'           => 'choosing',
                'round'           => 0,
                'startLives'      => $lives,
                'lives'           => collect($players)->mapWithKeys(fn ($p) => [$p['id'] => $lives])->all(),
                'out'             => collect($players)->mapWithKeys(fn ($p) => [$p['id'] => false])->all(),
                'eliminatedRound' => [],
                'choices'         => [],
                'kegPlayerId'     => $players[0]['id'],
                'currentPlayerIndex' => 0,
                'reveal'          => null,
                'revealSeq'       => 0,
                'history'         => [],
                'startedAt'       => now()->getTimestampMs(),
            ];

            $away = array_merge($this->presence->awayIds($roomId), $this->presence->autoplayIds($roomId));
            $this->playTime->startGame($roomId, array_diff(array_column($players, 'id'), $away));

            $this->startRound($roomId, $state, $players, first: true);
        });
    }

    /**
     * Nouvelle manche, choix remis à zéro, minuteur commun. Le tonneau apparaît devant un joueur tiré
     * au hasard à la 1re manche, puis reste là où il a explosé (s'il y a éliminé quelqu'un : devant
     * le joueur en jeu suivant, à sa gauche).
     */
    private function startRound(string $roomId, array $state, array $players, bool $first = false): void
    {
        $alive = $this->alivePlayers($players, $state);
        if ($first || empty($state['reveal']['targetId'])) {
            $keg = $alive[random_int(0, count($alive) - 1)]['id'];
        } else {
            $state['kegPlayerId'] = $state['reveal']['targetId'];
            $keg = $this->kegStart($players, $state);
        }

        $state['round']++;
        $state['phase']              = 'choosing';
        $state['choices']            = [];
        $state['kegPlayerId']        = $keg;
        $state['currentPlayerIndex'] = $this->seatOf($players, $keg);
        $state['reveal']             = null;
        unset($state['revealAt']);

        $this->store->persist($roomId, $state);
        $this->log($roomId, $keg, 'round_started', ['round' => $state['round']]);
        broadcast(new KegRoundStarted($roomId, $state['round'], $keg, array_column($players, 'id')));

        // 1re manche : plus de temps (les joueurs arrivent à la table) ; on peut déjà choisir.
        $delay = $first ? (int) config('le_tonneau.first_round_extra_seconds', 7) : 0;
        $state = $this->timer->start($roomId, $state, null, $delay, (int) config('le_tonneau.choice_seconds', 13) * 1000);

        // les IA (et joueurs passés en IA) choisissent tout de suite
        $auto = $this->presence->autoplayIds($roomId);
        foreach ($alive as $p) {
            if (in_array($p['id'], $auto, true)) {
                $state = $this->record($roomId, $state, $players, $p['id'], $this->botFor($roomId, $p['id'])->decide(
                    $this->distance($players, $state, $p['id']), count($alive),
                ));
            }
        }
        $this->resolveIfComplete($roomId, $state, $players);
    }

    private function botFor(string $roomId, string $playerId): TonneauBot
    {
        $room = Room::with('players')->find($roomId);

        return $room?->players->firstWhere('id', (int) $playerId)?->is_bot
            ? $this->bot->withMistakes((float) config('game.bot_mistake_rate', 0))
            : $this->bot;
    }

    // =========================================================================
    // Choix
    // =========================================================================

    public function choose(string $roomId, string $playerId, int $value): void
    {
        $this->lock->run($roomId, function () use ($roomId, $playerId, $value) {
            abort_unless($this->store->exists($roomId), 409, "La partie n'est pas en cours.");
            $state = $this->store->get($roomId);
            abort_if($this->isPaused($state), 409, "La partie est en pause : attends que l'hôte la reprenne.");
            abort_unless(($state['phase'] ?? null) === 'choosing', 400, "Ce n'est pas le moment de choisir.");
            abort_unless(array_key_exists($playerId, $state['lives'] ?? []) && empty($state['out'][$playerId]), 400, "Vous n'êtes plus en jeu.");
            abort_if(array_key_exists($playerId, $state['choices'] ?? []), 400, 'Vous avez déjà choisi.');

            $room    = Room::with('players')->findOrFail($roomId);
            $players = RoomPlayers::ordered($room);
            $state   = $this->record($roomId, $state, $players, $playerId, $value);
            $this->resolveIfComplete($roomId, $state, $players);
        });
        $this->playTime->humanAction($roomId, $playerId);
    }

    private function record(string $roomId, array $state, array $players, string $playerId, int $value): array
    {
        $state['choices'][$playerId] = $value ? 1 : 0;
        $this->store->save($roomId, $state);
        broadcast(new PlayerChose($roomId, $playerId));

        return $state;
    }

    private function resolveIfComplete(string $roomId, array $state, array $players): void
    {
        $alive = $this->alivePlayers($players, $state);
        foreach ($alive as $p) {
            if (!array_key_exists($p['id'], $state['choices'])) {
                return;
            }
        }
        $this->resolve($roomId, $state, $players);
    }

    /** Fin du temps : l'IA choisit pour ceux qui n'ont pas choisi, puis révélation. */
    public function autoPlay(string $roomId, int $turnSeq): void
    {
        if (!$this->timer->isExpired($roomId, $turnSeq, self::TURN_PHASES) || !Room::whereKey($roomId)->exists()) {
            return;
        }
        try {
            $this->lock->run($roomId, function () use ($roomId, $turnSeq) {
                if (!$this->timer->isExpired($roomId, $turnSeq, self::TURN_PHASES)) {
                    return;
                }
                $room    = Room::with('players')->findOrFail($roomId);
                $players = RoomPlayers::ordered($room);
                $state   = $this->store->get($roomId);
                $alive   = $this->alivePlayers($players, $state);
                $started = isset($state['turnStartsAt']) ? \Illuminate\Support\Carbon::createFromTimestampMs($state['turnStartsAt']) : null;

                foreach ($alive as $p) {
                    if (array_key_exists($p['id'], $state['choices'])) {
                        continue;
                    }
                    $this->log($roomId, $p['id'], 'turn_timeout', ['phase' => 'choosing']);
                    $this->playTime->autoTurn($roomId, $p['id'], $started);
                    $state = $this->record($roomId, $state, $players, $p['id'], $this->botFor($roomId, $p['id'])->decide(
                        $this->distance($players, $state, $p['id']), count($alive),
                    ));
                }
                $this->resolve($roomId, $state, $players);
            });
        } catch (HttpException $e) {
            Log::warning("autoPlay {$roomId} : {$e->getMessage()}");
        }
    }

    /** Un joueur quitte l'écran : rien à raccourcir (le minuteur est commun à tous). */
    public function onPlayerAway(string $roomId, string $playerId): void {}

    // =========================================================================
    // Révélation : le tonneau avance et explose
    // =========================================================================

    private function resolve(string $roomId, array $state, array $players): void
    {
        $alive  = array_column($this->alivePlayers($players, $state), 'id');
        $start  = $this->kegStart($players, $state);
        $steps  = array_sum(array_intersect_key($state['choices'], array_flip($alive)));
        $from   = array_search($start, $alive, true);
        $target = $alive[($from + $steps) % count($alive)];

        $state['lives'][$target] = max(0, ($state['lives'][$target] ?? 0) - 1);
        $eliminated = $state['lives'][$target] <= 0;
        if ($eliminated) {
            $state['out'][$target]             = true;
            $state['eliminatedRound'][$target] = $state['round'];
            $this->playTime->close($roomId, $target);
        }

        $timings = $this->revealTimings(count($alive), $steps);
        $state['reveal'] = $timings + [
            'round'      => $state['round'],
            'startId'    => $start,
            // tableau (pas d'objet : l'état passe par le cache, qui refuse les classes) ; objet JSON à l'envoi
            'choices'    => array_intersect_key($state['choices'], array_flip($alive)),
            'steps'      => $steps,
            'path'       => array_map(fn ($i) => $alive[($from + $i) % count($alive)], range(0, $steps)),
            'targetId'   => $target,
            'livesLeft'  => $state['lives'][$target],
            'eliminated' => $eliminated,
        ];
        $state['history'][] = [
            'round'    => $state['round'],
            'startId'  => $start,
            'choices'  => $state['choices'],
            'steps'    => $steps,
            'targetId' => $target,
        ];
        $state['phase']     = 'reveal';
        $state['revealSeq'] = ($state['revealSeq'] ?? 0) + 1;
        $state['revealAt']  = now()->getTimestampMs() + $timings['durationMs'];
        [$state] = $this->timer->freeze($state); // le TurnTimeout de la manche ne fera plus rien

        $this->store->persist($roomId, $state);
        $this->log($roomId, $target, 'keg_exploded', ['round' => $state['round'], 'steps' => $steps, 'eliminated' => $eliminated]);
        broadcast(new KegExploded($roomId, self::revealPayload($state['reveal'])));

        RevealTimeout::dispatch($roomId, $state['revealSeq'])->delay(now()->addMilliseconds($timings['durationMs'] + 300));
    }

    /** Révélation telle qu'envoyée aux clients : les choix en objet JSON { playerId: 0|1 }. */
    private static function revealPayload(array $reveal): array
    {
        return ['choices' => (object) ($reveal['choices'] ?? [])] + $reveal;
    }

    public function continueAfterReveal(string $roomId, int $revealSeq): void
    {
        // vérif sans verrou d'abord (file synchrone : le job tourne pendant l'action qui l'a programmé)
        $peek = $this->store->cached($roomId);
        if ($peek === null || ($peek['revealSeq'] ?? null) !== $revealSeq || now()->getTimestampMs() < ($peek['revealAt'] ?? PHP_INT_MAX)) {
            return;
        }
        try {
            $this->lock->run($roomId, function () use ($roomId, $revealSeq) {
                $state = $this->store->cached($roomId);
                if ($state === null || ($state['phase'] ?? null) !== 'reveal' || ($state['revealSeq'] ?? null) !== $revealSeq) {
                    return;
                }
                if ($this->isPaused($state) || now()->getTimestampMs() < ($state['revealAt'] ?? PHP_INT_MAX)) {
                    return; // la reprise (ou le bon job) enchaînera
                }
                $room = Room::with('players')->find($roomId);
                if (!$room) {
                    return;
                }
                $players = RoomPlayers::ordered($room);

                if (count($this->alivePlayers($players, $state)) <= 1) {
                    $this->finishGame($roomId, $state, $players);
                    return;
                }
                if (!empty($state['stopRequested'])) {
                    $this->finishGame($roomId, $state, $players, 'stopped');
                    return;
                }
                $this->startRound($roomId, $state, $players);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // une action est en cours : un nouveau job suivra (reprise / autre révélation)
        }
    }

    // =========================================================================
    // Fin de partie
    // =========================================================================

    private function finishGame(string $roomId, array $state, array $players, ?string $reason = null): void
    {
        $rankings  = $this->finalRankings($state, $players);
        $winnerIds = array_values(array_map(fn ($r) => $r['userId'], array_filter($rankings, fn ($r) => $r['isWinner'])));
        $survivors = array_column($this->alivePlayers($players, $state), 'id');

        $this->log($roomId, $winnerIds[0] ?? 'system', 'game_over', [
            'winnerIds' => $winnerIds,
            'survivors' => $survivors,
            'reason'    => $reason,
        ]);

        $this->results->record($roomId, $rankings, TonneauSummary::build($state, $players, $rankings, $reason));
        $this->store->forget($roomId);
        Room::whereKey($roomId)->update(['status' => 'finished', 'paused_at' => null]);

        broadcast(new GameOver($roomId, $winnerIds[0] ?? null, $survivors, $winnerIds, $reason));
    }

    /**
     * Classement : les joueurs en jeu d'abord (le plus de vies devant), puis les éliminés, du dernier
     * tombé au premier. Égalité = ex aequo. Gagnant = joueur en jeu classé 1er (plusieurs si arrêtée).
     */
    private function finalRankings(array $state, array $players): array
    {
        $keys = [];
        foreach ($players as $p) {
            $alive = empty($state['out'][$p['id']]);
            $keys[$p['id']] = $alive
                ? [1, $state['lives'][$p['id']] ?? 0, 0]
                : [0, $state['eliminatedRound'][$p['id']] ?? 0, 0];
        }
        $ranks    = GameResults::ranks($keys);
        $anyAlive = collect($players)->contains(fn ($p) => empty($state['out'][$p['id']]));

        return array_map(fn ($p) => [
            'userId'   => $p['id'],
            'rank'     => $ranks[$p['id']],
            'isWinner' => $ranks[$p['id']] === 1 && (!$anyAlive || empty($state['out'][$p['id']])),
            'score'    => (int) ($state['lives'][$p['id']] ?? 0),
        ], $players);
    }

    // =========================================================================
    // Abandon / arrêt voté
    // =========================================================================

    public function abandon(string $roomId, string $playerId): void
    {
        $this->lock->run($roomId, function () use ($roomId, $playerId) {
            abort_unless($this->store->exists($roomId), 409, "La partie n'est pas en cours.");
            abort_if(RoomPlayers::isAbandoned($roomId, $playerId), 409, 'Vous avez déjà abandonné cette partie.');

            $room    = Room::with('players')->findOrFail($roomId);
            $players = RoomPlayers::ordered($room);
            $state   = $this->store->get($roomId);

            RoomPlayers::markAbandoned($roomId, $playerId);
            $this->playTime->close($roomId, $playerId);
            $this->presence->setAway($roomId, $playerId, true);
            $this->presence->setAutoplay($roomId, $playerId, true);
            $this->log($roomId, $playerId, 'abandoned', ['phase' => $state['phase']]);

            $wasAlive = empty($state['out'][$playerId]);
            if ($wasAlive) {
                $state['out'][$playerId]             = true;
                $state['eliminatedRound'][$playerId] = $state['round'];
                unset($state['choices'][$playerId]);
            }
            $this->store->persist($roomId, $state);

            broadcast(new PlayerAbandoned($roomId, $playerId, $wasAlive));
            broadcast(new PlayerPresenceChanged($roomId, $playerId, true));

            if ($wasAlive && count($this->alivePlayers($players, $state)) <= 1) {
                $this->finishGame($roomId, $state, $players);
                return;
            }
            // il était le dernier à devoir choisir : on révèle
            if ($wasAlive && ($state['phase'] ?? null) === 'choosing' && !$this->isPaused($state)) {
                $this->resolveIfComplete($roomId, $state, $players);
            }
        });
    }

    public function stop(string $roomId): void
    {
        $this->lock->run($roomId, function () use ($roomId) {
            if (!$this->store->exists($roomId)) {
                return;
            }
            $room    = Room::with('players')->findOrFail($roomId);
            $players = RoomPlayers::ordered($room);
            $state   = $this->store->get($roomId);

            // manche en cours : on la laisse finir (explosion comprise), puis la partie s'arrête
            if (in_array($state['phase'] ?? null, ['choosing', 'reveal'], true) && ($state['round'] ?? 0) > 0) {
                $state['stopRequested'] = true;
                $this->store->persist($roomId, $state);
                $this->log($roomId, 'system', 'stop_requested', ['round' => $state['round']]);
                return;
            }
            $this->finishGame($roomId, $state, $players, 'stopped');
        });
    }

    // =========================================================================
    // Pause / reprise
    // =========================================================================

    public function pause(string $roomId): void
    {
        $this->lock->run($roomId, function () use ($roomId) {
            abort_unless($this->store->exists($roomId), 409, "La partie n'est pas en cours.");
            $state = $this->store->get($roomId);
            abort_if($this->isPaused($state), 409, 'La partie est déjà en pause.');

            $now       = now()->getTimestampMs();
            $remaining = null;
            if (($state['phase'] ?? null) === 'choosing') {
                [$state, $remaining] = $this->timer->freeze($state);
            } elseif (($state['phase'] ?? null) === 'reveal' && isset($state['revealAt'])) {
                $remaining = max(0, $state['revealAt'] - $now);
                unset($state['revealAt']);
            }

            $state['paused'] = ['at' => $now, 'remainingMs' => $remaining];
            $this->store->persist($roomId, $state);
            $this->playTime->stopAll($roomId);
            $this->log($roomId, 'system', 'paused', ['phase' => $state['phase'], 'remainingMs' => $remaining]);

            broadcast(new GamePaused($roomId, true, $now));
        });
    }

    public function resume(string $roomId): void
    {
        $this->lock->run($roomId, function () use ($roomId) {
            abort_unless($this->store->exists($roomId), 409, "La partie n'est pas en cours.");
            $state = $this->store->get($roomId);
            abort_unless($this->isPaused($state), 409, "La partie n'est pas en pause.");

            $remaining = $state['paused']['remainingMs'] ?? null;
            $pausedMs  = now()->getTimestampMs() - ($state['paused']['at'] ?? 0);
            unset($state['paused']);
            $this->store->persist($roomId, $state);
            $this->log($roomId, 'system', 'resumed', ['pausedMs' => $pausedMs]);

            $this->playTime->resumeAll($roomId, array_merge($this->presence->awayIds($roomId), $this->presence->autoplayIds($roomId)));
            broadcast(new GamePaused($roomId, false));

            $minMs = config('game.resume_min_seconds', 5) * 1000;
            if (($state['phase'] ?? null) === 'choosing') {
                $this->timer->start($roomId, $state, null, 0, max($minMs, $remaining ?? 0));
            } elseif (($state['phase'] ?? null) === 'reveal') {
                $ms = max(1000, $remaining ?? 0);
                $state['revealAt'] = now()->getTimestampMs() + $ms;
                $this->store->persist($roomId, $state);
                RevealTimeout::dispatch($roomId, $state['revealSeq'])->delay(now()->addMilliseconds($ms + 300));
            }
        });
    }
}
