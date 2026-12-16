<?php

namespace App\Games\LeDernierVerre;

use App\Game\Contracts\GameEngine;
use App\Game\Events\{GameOver, GamePaused, PlayerAbandoned, PlayerPresenceChanged};
use App\Game\Support\{GameLock, GameResults, GameStateStore, PlayTime, Presence, RoomPlayers, TurnTimer};
use App\Games\LeDernierVerre\Events\{CardsDealt, CardsPosed, Denounced, RoundStarted};
use App\Games\LeDernierVerre\Jobs\{DealTimeout, RevealTimeout};
use App\Models\{GameLog, Room};
use Illuminate\Support\Facades\{Cache, Log};
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Règles du « Dernier Verre » (bluff + ivresse). L'infrastructure commune (état, verrou, minuteur,
 * présence, résultats) vient de App\Game\Support ; ce moteur ne contient que le déroulé du jeu.
 *
 * Déroulé d'une manche : on distribue 5 cartes, un rang est imposé. À son tour, chacun POSE 1 à 3
 * cartes face cachée (« ce sont des <rang> ») OU DÉNONCE la pose précédente. À la dénonce on révèle :
 * annonce vraie → l'accusateur boit, sinon le poseur boit. Boire = +1 verre, puis tirage de coma
 * (proba = verres / maxDrunk). Coma = éliminé. Dernier conscient = vainqueur.
 */
class LeDernierVerreEngine implements GameEngine
{
    /** Phases où un joueur a la main (minuteur + IA). La révélation, elle, est pilotée par RevealTimeout. */
    private const TURN_PHASES = ['playing'];

    /** Délai avant que le serveur distribue lui-même si aucun client ne l'a fait (cf. autoDeal). */
    public const DEAL_TIMEOUT_SECONDS = 8;

    public function __construct(
        private readonly GameStateStore $store,
        private readonly GameLock $lock,
        private readonly TurnTimer $timer,
        private readonly Presence $presence,
        private readonly GameResults $results,
        private readonly LdvDeck $deck,
        private readonly LdvBot $bot,
        private readonly PlayTime $playTime,
    ) {}

    // =========================================================================
    // Helpers joueurs
    // =========================================================================

    /** Joueurs encore conscients (non éliminés par coma / abandon). */
    private function awakePlayers(array $players, array $out): array
    {
        return collect($players)->reject(fn ($p) => !empty($out[$p['id']]))->values()->all();
    }

    private function nextAwakeIndex(int $current, array $players, array $out): int
    {
        $n = count($players);
        for ($i = 1; $i <= $n; $i++) {
            $next = ($current + $i) % $n;
            if (empty($out[$players[$next]['id']])) {
                return $next;
            }
        }
        return $current;
    }

    private function seatOf(array $players, string $playerId): int
    {
        return (int) collect($players)->search(fn ($p) => $p['id'] === $playerId);
    }

    private function assertCurrentPlayer(array $state, array $players, string $playerId): bool
    {
        return $state['currentPlayerIndex'] === $this->seatOf($players, $playerId);
    }

    private function maxDrunk(array $state): int
    {
        return $state['maxDrunk'] ?? config('le_dernier_verre.maxDrunk', 6);
    }

    // =========================================================================
    // Minuteur / pause
    // =========================================================================

    private function startTurn(string $roomId, array $state, int $delaySeconds = 0, ?int $maxMs = null): void
    {
        $this->timer->start($roomId, $state, $this->currentPlayerId($roomId, $state), $delaySeconds, $maxMs);
    }

    private function isPaused(?array $state): bool
    {
        return !empty($state['paused']);
    }

    private function abortIfPaused(array $state): void
    {
        abort_if($this->isPaused($state), 409, "La partie est en pause : attends que l'hôte la reprenne.");
    }

    private function currentPlayerId(string $roomId, array $state): ?string
    {
        return RoomPlayers::idAt($roomId, $state['currentPlayerIndex'] ?? -1);
    }

    public function onPlayerAway(string $roomId, string $playerId): void
    {
        try {
            $this->lock->run($roomId, function () use ($roomId, $playerId) {
                $state = $this->store->cached($roomId);
                if ($state === null || $this->isPaused($state)) {
                    return;
                }
                if (!in_array($state['phase'] ?? null, self::TURN_PHASES, true)
                    || $this->currentPlayerId($roomId, $state) !== $playerId) {
                    return;
                }
                $this->startTurn($roomId, $state); // son tour est raccourci (l'IA jouera vite)
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // une action est en cours : le prochain tour tiendra compte de l'absence
        }
    }

    public function autoPlay(string $roomId, int $turnSeq): void
    {
        if (!$this->timer->isExpired($roomId, $turnSeq, self::TURN_PHASES)) {
            return;
        }
        if (!Room::whereKey($roomId)->exists()) {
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

                if (!isset($players[$state['currentPlayerIndex']])) {
                    Log::warning("autoPlay {$roomId} : aucun joueur à l'index {$state['currentPlayerIndex']}");
                    return;
                }

                $playerId = $players[$state['currentPlayerIndex']]['id'];
                $hand     = array_values($state['hands'][$playerId] ?? []);
                $bot      = $room->players->firstWhere('id', (int) $playerId)?->is_bot
                    ? $this->bot->withMistakes((float) config('game.bot_mistake_rate', 0))
                    : $this->bot;

                $this->log($roomId, $playerId, 'turn_timeout', ['phase' => $state['phase']]);
                $this->playTime->autoTurn($roomId, $playerId, isset($state['turnStartsAt'])
                    ? \Illuminate\Support\Carbon::createFromTimestampMs($state['turnStartsAt']) : null);

                $decision = $bot->decide($hand, $state['tableRank'], $state['lastPlay'] ?? null, !empty($state['firstOfRound']));

                if ($decision['action'] === 'challenge') {
                    $this->doChallenge($roomId, $playerId);
                } else {
                    $this->doPlay($roomId, $playerId, $decision['cardIds']);
                }
            });
        } catch (HttpException $e) {
            Log::warning("autoPlay {$roomId} : {$e->getMessage()}");
        }
    }

    // =========================================================================
    // Logging
    // =========================================================================

    private function log(string $roomId, string $playerId, string $action, array $data = []): void
    {
        GameLog::record($roomId, $playerId, $action, $data);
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
        $hands   = $state['hands'] ?? [];

        return [
            'phase'              => $state['phase'],
            'round'              => $state['round'],
            'tableRank'          => $state['tableRank'],
            'currentPlayerIndex' => $state['currentPlayerIndex'],
            'starterIndex'       => $state['starterIndex'] ?? $state['currentPlayerIndex'],
            'playerIds'          => array_column($players, 'id'),
            'drunk'              => (object) ($state['drunk'] ?? []),
            'out'                => (object) ($state['out'] ?? []),
            'maxDrunk'           => $this->maxDrunk($state),
            'firstOfRound'       => !empty($state['firstOfRound']),
            'pileCount'          => count($state['pile'] ?? []),
            // pose précédente : seulement QUI et COMBIEN (les cartes restent cachées jusqu'à la dénonce)
            'lastPlay'           => isset($state['lastPlay'])
                ? ['by' => $state['lastPlay']['by'], 'count' => $state['lastPlay']['count']]
                : null,
            'handCounts'         => collect($players)->mapWithKeys(fn ($p) => [$p['id'] => count($hands[$p['id']] ?? [])])->all(),
            'myHand'             => array_values($hands[$playerId] ?? []),
            // révélation en cours : on expose tout (cartes retournées comprises) pour la reprise après refresh
            'reveal'             => ($state['phase'] ?? null) === 'reveal' ? ($state['reveal'] ?? null) : null,
            'turnStartsAt'       => $state['turnStartsAt'] ?? null,
            'turnDeadline'       => $state['turnDeadline'] ?? null,
            'serverNow'          => now()->getTimestampMs(),
            'stopRequested'      => !empty($state['stopRequested']),
            'pausedAt'           => $state['paused']['at'] ?? null,
        ];
    }

    // =========================================================================
    // start — 1re manche (appelé par l'host à l'arrivée sur la table)
    // =========================================================================

    public function start(string $roomId): void
    {
        $room    = Room::with('players', 'game')->findOrFail($roomId);
        $players = RoomPlayers::ordered($room);
        $n       = count($players);
        $config  = config("le_dernier_verre.config.{$n}");

        if ($room->status->value === 'finished') {
            abort(409, 'La partie est terminée.');
        }
        if ($this->store->exists($roomId)) {
            abort(409, 'La partie est déjà en cours.');
        }
        if ($config === null) {
            abort(422, "Nombre de joueurs non supporté ({$n}). Il faut entre 2 et 4 joueurs.");
        }

        $maxDrunk     = $room->gameSettings()['maxDrunk'] ?? config('le_dernier_verre.maxDrunk', 6);
        $starterIndex = random_int(0, $n - 1);

        $state = [
            'phase'              => 'dealing',
            'round'              => 1,
            'tableRank'          => $this->deck->randomRank(),
            'drunk'              => collect($players)->mapWithKeys(fn ($p) => [$p['id'] => 0])->all(),
            'out'                => collect($players)->mapWithKeys(fn ($p) => [$p['id'] => false])->all(),
            'hands'              => [],
            'pile'               => [],
            'lastPlay'           => null,
            'firstOfRound'       => true,
            'currentPlayerIndex' => $starterIndex,
            'starterIndex'       => $starterIndex,
            'startCards'         => $config['startCards'],
            'maxDrunk'           => $maxDrunk,
            'reveal'             => null,
            'revealSeq'          => 0,
            'eliminatedRound'    => [],
            'startedAt'          => now()->getTimestampMs(),
            'dealAt'             => now()->getTimestampMs() + self::DEAL_TIMEOUT_SECONDS * 1000,
            'history'            => [],
        ];

        $this->store->persist($roomId, $state);
        $this->log($roomId, $players[$starterIndex]['id'], 'round_started', ['round' => 1, 'tableRank' => $state['tableRank']]);

        $away = array_merge($this->presence->awayIds($roomId), $this->presence->autoplayIds($roomId));
        $this->playTime->startGame($roomId, array_diff(array_column($players, 'id'), $away));

        broadcast(new RoundStarted($roomId, 1, $state['tableRank'], $starterIndex, array_column($players, 'id')));
        $this->scheduleDeal($roomId, 1);
    }

    // =========================================================================
    // deal
    // =========================================================================

    public function deal(string $roomId, string $callerId): array
    {
        return Cache::lock("deal:{$roomId}", 10)->block(10, function () use ($roomId, $callerId) {
            $room    = Room::with('players')->findOrFail($roomId);
            $players = RoomPlayers::ordered($room);
            $state   = $this->store->get($roomId);

            if (($state['phase'] ?? null) === 'dealing') {
                $state['hands']        = $this->deck->deal($state['deck'] ?? $this->deck->fresh(), $players, $state['startCards'], $state['out']);
                $state['pile']         = [];
                $state['lastPlay']     = null;
                $state['firstOfRound'] = true;
                $state['phase']        = 'playing';
                unset($state['dealAt'], $state['deck']);

                // le joueur qui ouvre : starterIndex (toujours conscient), sinon le suivant
                $start = $state['starterIndex'] ?? $this->nextAwakeIndex($state['currentPlayerIndex'], $players, $state['out']);
                if (!empty($state['out'][$players[$start]['id']])) {
                    $start = $this->nextAwakeIndex($start, $players, $state['out']);
                }
                $state['currentPlayerIndex'] = $start;

                $this->store->save($roomId, $state);
                $this->log($roomId, $callerId, 'cards_dealt', ['round' => $state['round']]);

                $counts = collect($players)->mapWithKeys(fn ($p) => [$p['id'] => count($state['hands'][$p['id']] ?? [])])->all();
                broadcast(new CardsDealt($roomId, $state['tableRank'], $counts));

                $this->startTurn($roomId, $state);
                $state = $this->store->get($roomId);
            }

            return array_values($state['hands'][$callerId] ?? []);
        });
    }

    private function scheduleDeal(string $roomId, int $round): void
    {
        DealTimeout::dispatch($roomId, $round)->delay(now()->addSeconds(self::DEAL_TIMEOUT_SECONDS));
    }

    public function autoDeal(string $roomId, int $round): void
    {
        if (!Room::whereKey($roomId)->exists() || !$this->store->exists($roomId)) {
            return;
        }
        $state = $this->store->get($roomId);
        if (($state['phase'] ?? null) !== 'dealing' || ($state['round'] ?? null) !== $round) {
            return;
        }
        if (now()->getTimestampMs() < ($state['dealAt'] ?? PHP_INT_MAX)) {
            return;
        }

        Log::warning("autoDeal {$roomId} : manche {$round} distribuée par le serveur, aucun client ne l'a demandée.");
        try {
            $this->deal($roomId, 'system');
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // un client distribue au même moment : rien à faire
        }
    }

    // =========================================================================
    // play — poser 1 à 3 cartes face cachée
    // =========================================================================

    public function play(string $roomId, string $playerId, array $cardIds): void
    {
        $this->lock->run($roomId, fn () => $this->doPlay($roomId, $playerId, $cardIds));
        $this->playTime->humanAction($roomId, $playerId);
    }

    private function doPlay(string $roomId, string $playerId, array $cardIds): void
    {
        $room    = Room::with('players')->findOrFail($roomId);
        $players = RoomPlayers::ordered($room);
        $state   = $this->store->get($roomId);
        $this->abortIfPaused($state);

        if (($state['phase'] ?? null) !== 'playing') {
            abort(400, "Ce n'est pas le moment de poser des cartes.");
        }
        if (!$this->assertCurrentPlayer($state, $players, $playerId)) {
            abort(400, "Ce n'est pas votre tour.");
        }

        $ids  = array_values(array_unique(array_map('intval', $cardIds)));
        if (count($ids) < 1 || count($ids) > 3) {
            abort(400, 'Pose 1 à 3 cartes.');
        }

        $hand   = $state['hands'][$playerId] ?? [];
        $byId   = collect($hand)->keyBy('id');
        $posed  = [];
        foreach ($ids as $cid) {
            abort_unless($byId->has($cid), 400, 'Carte introuvable dans votre main.');
            $posed[] = $byId->get($cid);
        }

        $state['hands'][$playerId] = collect($hand)->reject(fn ($c) => in_array($c['id'], $ids, true))->values()->all();
        $state['pile']             = array_merge($state['pile'] ?? [], $posed);
        $state['lastPlay']         = ['by' => $playerId, 'cards' => $posed, 'count' => count($posed)];
        $state['firstOfRound']     = false;
        $state['currentPlayerIndex'] = $this->nextAwakeIndex($state['currentPlayerIndex'], $players, $state['out']);

        $this->store->save($roomId, $state);
        $this->log($roomId, $playerId, 'cards_posed', ['count' => count($posed)]);

        broadcast(new CardsPosed($roomId, $playerId, count($posed), count($state['pile']), $state['currentPlayerIndex']));

        $this->startTurn($roomId, $state);
    }

    // =========================================================================
    // challenge — « Menteur ! »
    // =========================================================================

    public function challenge(string $roomId, string $playerId): void
    {
        $this->lock->run($roomId, fn () => $this->doChallenge($roomId, $playerId));
        $this->playTime->humanAction($roomId, $playerId);
    }

    private function doChallenge(string $roomId, string $playerId): void
    {
        $room    = Room::with('players')->findOrFail($roomId);
        $players = RoomPlayers::ordered($room);
        $state   = $this->store->get($roomId);
        $this->abortIfPaused($state);

        if (($state['phase'] ?? null) !== 'playing') {
            abort(400, "Ce n'est pas le moment de dénoncer.");
        }
        if (empty($state['lastPlay']) || !empty($state['firstOfRound'])) {
            abort(400, 'Rien à dénoncer : personne n\'a encore posé cette manche.');
        }
        if (!$this->assertCurrentPlayer($state, $players, $playerId)) {
            abort(400, "Ce n'est pas votre tour.");
        }

        $lastPlay = $state['lastPlay'];
        $truthful = $this->deck->claimTruthful($lastPlay['cards'], $state['tableRank']);
        $loser    = $truthful ? $playerId : $lastPlay['by'];
        $maxDrunk = $this->maxDrunk($state);

        $state['drunk'][$loser] = min($maxDrunk, ($state['drunk'][$loser] ?? 0) + 1);
        $drunkTo = $state['drunk'][$loser];
        $coma    = mt_rand() / mt_getrandmax() < ($drunkTo / $maxDrunk);
        if ($coma) {
            $state['out'][$loser]             = true;
            $state['eliminatedRound'][$loser] = $state['round'];
            $this->playTime->close($roomId, $loser);
        }

        $state['reveal'] = [
            'challengerId' => $playerId,
            'accusedId'    => $lastPlay['by'],
            'loserId'      => $loser,
            'truthful'     => $truthful,
            'cards'        => $lastPlay['cards'],
            'drunkTo'      => $drunkTo,
            'coma'         => $coma,
        ];
        $state['phase']        = 'reveal';
        $state['revealSeq']    = ($state['revealSeq'] ?? 0) + 1;
        $state['turnDeadline'] = null;
        $seconds               = config('le_dernier_verre.reveal_display_seconds', 5);
        $state['revealAt']     = now()->getTimestampMs() + $seconds * 1000;

        $this->store->persist($roomId, $state);
        $this->log($roomId, $playerId, 'denounced', ['truthful' => $truthful, 'loser' => $loser, 'coma' => $coma]);

        broadcast(new Denounced($roomId, $playerId, $lastPlay['by'], $loser, $truthful, $lastPlay['cards'], $drunkTo, $coma));

        RevealTimeout::dispatch($roomId, $state['revealSeq'])->delay(now()->addMilliseconds($seconds * 1000 + 1000));
    }

    // =========================================================================
    // continueAfterReveal — manche suivante (ou fin de partie) après l'affichage de la dénonce
    // =========================================================================

    public function continueAfterReveal(string $roomId, int $revealSeq, bool $auto = false): void
    {
        if ($auto) {
            $cached = $this->store->cached($roomId);
            if (($cached['phase'] ?? null) !== 'reveal'
                || ($cached['revealSeq'] ?? null) !== $revealSeq
                || now()->getTimestampMs() < ($cached['revealAt'] ?? PHP_INT_MAX)) {
                return;
            }
        }

        try {
            $this->lock->run($roomId, function () use ($roomId, $revealSeq, $auto) {
                if (!$this->store->exists($roomId)) {
                    return;
                }
                $state = $this->store->get($roomId);
                if (($state['phase'] ?? null) !== 'reveal' || ($state['revealSeq'] ?? null) !== $revealSeq) {
                    return;
                }
                if ($this->isPaused($state)) {
                    return; // la reprise reprogrammera la suite
                }
                if ($auto && now()->getTimestampMs() < ($state['revealAt'] ?? PHP_INT_MAX)) {
                    return;
                }

                $room    = Room::with('players')->find($roomId);
                if (!$room) {
                    return;
                }
                $players = RoomPlayers::ordered($room);
                $awake   = $this->awakePlayers($players, $state['out']);

                // archive de la manche (bilan de fin de partie)
                $state['history'][] = [
                    'round'  => $state['round'],
                    'reveal' => $state['reveal'],
                    'drunk'  => $state['drunk'],
                ];

                if (count($awake) <= 1) {
                    $this->finishGame($roomId, $state, $players);
                    return;
                }
                if (!empty($state['stopRequested'])) {
                    $this->finishGame($roomId, $state, $players, 'stopped');
                    return;
                }

                // le perdant rouvre la manche (ou le suivant s'il est dans le coma)
                $loserSeat   = $this->seatOf($players, $state['reveal']['loserId']);
                $starterSeat = !empty($state['reveal']['coma'])
                    ? $this->nextAwakeIndex($loserSeat, $players, $state['out'])
                    : $loserSeat;

                $state['round']++;
                $state['tableRank']          = $this->deck->randomRank();
                $state['phase']              = 'dealing';
                $state['starterIndex']       = $starterSeat;
                $state['currentPlayerIndex'] = $starterSeat;
                $state['reveal']             = null;
                $state['pile']               = [];
                $state['lastPlay']           = null;
                $state['firstOfRound']       = true;
                unset($state['revealAt']);
                $state['dealAt']             = now()->getTimestampMs() + self::DEAL_TIMEOUT_SECONDS * 1000;

                $this->store->persist($roomId, $state);
                $this->log($roomId, 'system', 'round_started', ['round' => $state['round'], 'auto' => $auto]);

                broadcast(new RoundStarted($roomId, $state['round'], $state['tableRank'], $starterSeat, array_column($players, 'id')));
                $this->scheduleDeal($roomId, $state['round']);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            if (!$auto) {
                throw $e;
            }
        }
    }

    // =========================================================================
    // Fin de partie
    // =========================================================================

    private function finishGame(string $roomId, array $state, array $players, ?string $reason = null): void
    {
        $rankings  = $this->finalRankings($state, $players);
        $winnerIds = array_values(array_map(fn ($r) => $r['userId'], array_filter($rankings, fn ($r) => $r['isWinner'])));
        $survivors = array_values(array_map(fn ($p) => $p['id'], $this->awakePlayers($players, $state['out'])));

        $this->log($roomId, $winnerIds[0] ?? 'system', 'game_over', [
            'winnerIds' => $winnerIds,
            'survivors' => $survivors,
            'reason'    => $reason,
        ]);

        $this->results->record($roomId, $rankings, LdvSummary::build($state, $players, $rankings, $reason));
        $this->store->forget($roomId);
        Room::whereKey($roomId)->update(['status' => 'finished', 'paused_at' => null]);

        broadcast(new GameOver($roomId, $winnerIds[0] ?? null, $survivors, $winnerIds, $reason));
    }

    /**
     * Classement final : les conscients d'abord (le moins ivre devant), puis les éliminés du dernier
     * au premier tombé. Égalité = ex aequo. Gagnant = conscient classé 1er (plusieurs si partie arrêtée).
     * Score = sobriété restante (maxDrunk − verres).
     */
    private function finalRankings(array $state, array $players): array
    {
        $maxDrunk = $this->maxDrunk($state);
        $keys     = [];
        foreach ($players as $p) {
            $awake = empty($state['out'][$p['id']]);
            $keys[$p['id']] = $awake
                ? [1, $maxDrunk - ($state['drunk'][$p['id']] ?? 0), 0]
                : [0, $state['eliminatedRound'][$p['id']] ?? 0, 0];
        }
        $ranks    = GameResults::ranks($keys);
        $anyAwake = collect($players)->contains(fn ($p) => empty($state['out'][$p['id']]));

        return array_map(fn ($p) => [
            'userId'   => $p['id'],
            'rank'     => $ranks[$p['id']],
            'isWinner' => $ranks[$p['id']] === 1 && (!$anyAwake || empty($state['out'][$p['id']])),
            'score'    => $maxDrunk - ($state['drunk'][$p['id']] ?? 0),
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

            $wasAwake = empty($state['out'][$playerId]);
            if ($wasAwake) {
                $state['out'][$playerId]             = true;
                $state['eliminatedRound'][$playerId] = $state['round'];
            }

            // si c'était à lui de jouer, on passe au suivant tout de suite
            $onTurn = in_array($state['phase'] ?? null, self::TURN_PHASES, true)
                && $this->currentPlayerId($roomId, $state) === $playerId;
            if ($onTurn) {
                $state['currentPlayerIndex'] = $this->nextAwakeIndex($state['currentPlayerIndex'], $players, $state['out']);
            }

            $this->store->persist($roomId, $state);

            broadcast(new PlayerAbandoned($roomId, $playerId, $wasAwake));
            broadcast(new PlayerPresenceChanged($roomId, $playerId, true));

            if ($wasAwake && count($this->awakePlayers($players, $state['out'])) <= 1) {
                $this->finishGame($roomId, $state, $players);
                return;
            }

            if ($onTurn && !$this->isPaused($state)) {
                $this->startTurn($roomId, $state);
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

            // pendant une manche (pose ou révélation) : on laisse la manche en cours se terminer,
            // puis la partie s'arrête (cf. continueAfterReveal).
            if (in_array($state['phase'] ?? null, ['playing', 'reveal'], true)) {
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
            abort_if(($state['phase'] ?? null) === 'dealing', 409, 'Distribution en cours, réessaie dans un instant.');

            $now       = now()->getTimestampMs();
            $remaining = null;
            if (in_array($state['phase'] ?? null, self::TURN_PHASES, true)) {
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
            if (in_array($state['phase'] ?? null, self::TURN_PHASES, true)) {
                $this->startTurn($roomId, $state, 0, max($minMs, $remaining ?? 0));
            } elseif (($state['phase'] ?? null) === 'reveal') {
                $ms = max($minMs, $remaining ?? 0);
                $state['revealAt'] = now()->getTimestampMs() + $ms;
                $this->store->persist($roomId, $state);
                RevealTimeout::dispatch($roomId, $state['revealSeq'])->delay(now()->addMilliseconds($ms + 1000));
            }
        });
    }
}
