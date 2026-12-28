<?php

namespace App\Games\TarotAfricain;

use App\Game\Contracts\GameEngine;
use App\Game\Events\{GameOver, GamePaused, PlayerAbandoned, PlayerPresenceChanged};
use App\Game\Support\{GameLock, GameResults, GameStateStore, PlayTime, Presence, RoomPlayers, TurnTimer};
use App\Games\TarotAfricain\Events\{
    AllPlayersAnnounced, BlindRevealed, CardCommitted, CardPlayed, CardsDealt, DealerSet,
    PlayerAnnounced, RoundScored, TrickResolved
};
use App\Games\TarotAfricain\Jobs\{DealTimeout, NextRoundTimeout};
use App\Models\{GameLog, Room};
use Illuminate\Support\Facades\{Cache, Log};
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Règles du Tarot Africain. L'infrastructure commune (état, verrou, minuteur, présence)
 * vient de App\Game\Support ; ce moteur ne contient que le déroulé du jeu.
 */
class TarotAfricainEngine implements GameEngine
{
    /** Phases où un joueur a la main (minuteur + IA). */
    private const TURN_PHASES = ['announcing', 'playing', 'excuse'];

    /**
     * Délai avant que le serveur distribue lui-même si aucun client ne l'a fait
     * (en temps normal, les clients demandent leur main dès DealerSet, en moins d'une seconde).
     */
    public const DEAL_TIMEOUT_SECONDS = 8;

    /** Écart compté pour un joueur éliminé par abandon : il perd tout départage. */
    private const ABANDON_MISS = 99;

    public function __construct(
        private readonly GameStateStore $store,
        private readonly GameLock $lock,
        private readonly TurnTimer $timer,
        private readonly Presence $presence,
        private readonly GameResults $results,
        private readonly TarotDeck $deck,
        private readonly TarotBot $bot,
        private readonly PlayTime $playTime,
    ) {}

    // =========================================================================
    // Helpers joueurs
    // =========================================================================

    private function alivePlayers(array $players, array $lives): array
    {
        return collect($players)
            ->filter(fn($p) => ($lives[$p['id']] ?? 0) > 0)
            ->values()
            ->all();
    }

    private function nextAliveIndex(int $current, array $players, array $lives): int
    {
        $n = count($players);
        for ($i = 1; $i <= $n; $i++) {
            $next = ($current + $i) % $n;
            if (($lives[$players[$next]['id']] ?? 0) > 0) {
                return $next;
            }
        }
        return $current;
    }

    private function assertCurrentPlayer(array $state, array $players, string $playerId): bool
    {
        $expected = collect($players)->search(fn($p) => $p['id'] === $playerId);
        return $state['currentPlayerIndex'] === $expected;
    }

    /**
     * Manche jouée en « cartes simultanées » : tout le monde pose en même temps (face cachée),
     * puis on révèle d'un coup. La manche à 1 carte (déjà retournée d'un bloc) garde son flux.
     */
    private function isSimultaneousPlay(array $state): bool
    {
        return !empty($state['simultaneous']) && ($state['cardsPerPlayer'] ?? 1) > 1;
    }

    /**
     * Démarre le minuteur partagé d'un pli simultané (un seul décompte pour tous).
     * La durée s'adapte à qui reste à poser : temps humain complet s'il reste un joueur présent,
     * sinon cadence IA (2-7 s) pour ne pas figer la table pendant 20 s face à des bots.
     */
    private function startTrick(string $roomId, array $state, array $alive, int $delaySeconds = 0): void
    {
        $this->timer->start($roomId, $state, $this->trickPaceId($roomId, $state, $alive), $delaySeconds);
    }

    /**
     * Qui donne la cadence du minuteur partagé ? null = un humain présent doit encore poser
     * (on lui laisse son temps). Sinon l'id d'un restant (tous IA/absents) → durée « réflexion IA ».
     */
    private function trickPaceId(string $roomId, array $state, array $alive): ?string
    {
        $uncommitted = collect($alive)->reject(fn($p) => $this->hasCommitted($state, $p['id']));

        foreach ($uncommitted as $p) {
            $present = !$this->presence->isAway($roomId, $p['id']) && !$this->presence->isAutoplay($roomId, $p['id']);
            if ($present) {
                return null; // au moins un humain présent doit poser → temps humain complet
            }
        }

        return $uncommitted->first()['id'] ?? null; // plus que des IA/absents → cadence IA
    }

    /**
     * Retire la carte $cardId de la main de $playerId et l'ajoute au pli courant.
     * Partagé par le flux séquentiel et le flux simultané. Valide la carte et l'Excuse.
     * Mute $state (par référence). Renvoie la carte posée.
     */
    private function appendPlay(array &$state, string $playerId, int $cardId, ?int $excuseValue): array
    {
        $hand    = $state['hands'][$playerId] ?? [];
        $cardIdx = collect($hand)->search(fn($c) => $c['id'] === $cardId);

        if ($cardIdx === false) {
            abort(400, 'Carte introuvable dans votre main.');
        }

        $card = $hand[$cardIdx];

        // excuse = 0 ou 22
        $isExcuse = $card['value'] === null;
        if ($isExcuse && !in_array($excuseValue, [0, 22], true)) {
            abort(400, "Choisissez la valeur de l'Excuse : 0 ou 22.");
        }
        $excuseValue = $isExcuse ? $excuseValue : null;

        array_splice($state['hands'][$playerId], $cardIdx, 1);
        $state['trick'][] = ['playerId' => $playerId, 'card' => $card, 'excuseValue' => $excuseValue];

        return $card;
    }

    /** A joué sa carte dans le pli simultané en cours ? */
    private function hasCommitted(array $state, string $playerId): bool
    {
        return collect($state['trick'] ?? [])->contains(fn($t) => (string) $t['playerId'] === (string) $playerId);
    }

    /** Pli à diffuser (joueur + carte + valeur d'Excuse), réindexé proprement pour le JSON. */
    private function publicTrick(array $trick): array
    {
        return collect($trick)->map(fn($t) => [
            'playerId'    => (string) $t['playerId'],
            'card'        => $t['card'],
            'excuseValue' => $t['excuseValue'] ?? null,
        ])->values()->all();
    }

    // =========================================================================
    // Minuteur de tour + IA pour les joueurs absents
    // =========================================================================

    /** Démarre le tour du joueur courant (minuteur commun, cf. TurnTimer). */
    private function startTurn(string $roomId, array $state, int $delaySeconds = 0, ?int $maxMs = null): void
    {
        $this->timer->start($roomId, $state, $this->currentPlayerId($roomId, $state), $delaySeconds, $maxMs);
    }

    /** Partie en pause (cf. pause) : plus aucune action de jeu jusqu'à la reprise. */
    private function isPaused(?array $state): bool
    {
        return !empty($state['paused']);
    }

    private function abortIfPaused(array $state): void
    {
        abort_if($this->isPaused($state), 409, "La partie est en pause : attends que l'hôte la reprenne.");
    }

    /** Id du joueur à l'index courant (mêmes index que RoomPlayers::ordered : tri par position). */
    private function currentPlayerId(string $roomId, array $state): ?string
    {
        return RoomPlayers::idAt($roomId, $state['currentPlayerIndex'] ?? -1);
    }

    /**
     * Un joueur vient de quitter l'écran : si c'est à lui de jouer, on raccourcit son tour
     * (relance du minuteur à 3 s) au lieu de faire attendre les autres jusqu'au bout des 20 s.
     */
    public function onPlayerAway(string $roomId, string $playerId): void
    {
        try {
            $this->lock->run($roomId, function () use ($roomId, $playerId) {
                $state = $this->store->cached($roomId);
                if ($this->isPaused($state)) {
                    return; // le minuteur est gelé : la reprise tiendra compte de l'absence
                }

                if (($state['phase'] ?? null) === 'scoring' && RoomPlayers::hostId($roomId) === $playerId) {
                    $this->scheduleNextRound($roomId, $state, config('game.away_turn_seconds', 5));
                    return;
                }

                if ($state === null
                    || !in_array($state['phase'] ?? null, self::TURN_PHASES, true)
                    || $this->currentPlayerId($roomId, $state) !== $playerId) {
                    return;
                }
                $this->startTurn($roomId, $state);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // une action est en cours : le prochain tour tiendra compte de l'absence
        }
    }

    public function autoPlay(string $roomId, int $turnSeq): void
    {
        // 1re vérification sans verrou : en file « sync » (tests), le job est exécuté
        // pendant l'action qui l'a programmé, donc verrou déjà pris → on sort tout de suite.
        if (!$this->timer->isExpired($roomId, $turnSeq, self::TURN_PHASES)) {
            return;
        }

        // Room supprimée entre-temps (ex. plus personne de connecté, cf. rooms:prune-empty) : l'IA s'arrête
        if (!Room::whereKey($roomId)->exists()) {
            return;
        }

        try {
            $this->lock->run($roomId, function () use ($roomId, $turnSeq) {
                if (!$this->timer->isExpired($roomId, $turnSeq, self::TURN_PHASES)) {
                    return; // le joueur a agi juste avant
                }

                $room     = Room::with('players')->findOrFail($roomId);
                $players  = RoomPlayers::ordered($room);
                $state    = $this->store->get($roomId);

                // ───── Simultané : l'IA joue pour TOUS ceux qui n'ont pas encore posé ─────
                if ($this->isSimultaneousPlay($state) && ($state['phase'] ?? null) === 'playing') {
                    $this->autoPlaySimultaneous($roomId, $room, $players, $state);
                    return;
                }

                // Garde-fou : liste des joueurs incohérente avec l'état (ne devrait plus arriver)
                if (!isset($players[$state['currentPlayerIndex']])) {
                    Log::warning("autoPlay {$roomId} : aucun joueur à l'index {$state['currentPlayerIndex']} (" . count($players) . ' joueur(s) dans la room)');
                    return;
                }

                $playerId = $players[$state['currentPlayerIndex']]['id'];
                $hand     = $state['hands'][$playerId] ?? [];
                // IA ajoutée dans le lobby : se trompe de temps en temps ; un humain absent est joué sans erreur
                $bot      = $room->players->firstWhere('id', (int) $playerId)?->is_bot
                    ? $this->bot->withMistakes((float) config('game.bot_mistake_rate', 0))
                    : $this->bot;
                $alive    = $this->alivePlayers($players, $state['lives']);

                $this->log($roomId, $playerId, 'turn_timeout', ['phase' => $state['phase']]);
                // chronomètre de jeu : 2 tours d'affilée joués par l'IA = il n'est plus là
                $this->playTime->autoTurn($roomId, $playerId, isset($state['turnStartsAt'])
                    ? \Illuminate\Support\Carbon::createFromTimestampMs($state['turnStartsAt']) : null);

                if ($state['phase'] === 'announcing') {
                    $isLast    = (count($alive) - count($state['announcements'])) === 1;
                    $forbidden = $isLast ? $state['cardsPerPlayer'] - array_sum($state['announcements']) : null;
                    // manche à 1 carte : l'IA ne connaît pas sa carte, seulement celles des autres
                    $count     = $this->isBlindRound($state)
                        ? $bot->announceBlind($this->visibleCards($state, $playerId), $state['announcements'], $forbidden)
                        : $bot->announce($hand, count($alive) - 1, $state['cardsPerPlayer'], $forbidden);

                    $this->doAnnounce($roomId, $playerId, $count);
                    return;
                }

                if ($state['phase'] === 'excuse') {
                    $needed = ($state['announcements'][$playerId] ?? 0) - ($state['tricksWon'][$playerId] ?? 0);
                    $this->doChooseBlindExcuse($roomId, $playerId, $needed > 0 ? 22 : 0);
                    return;
                }

                $needed = ($state['announcements'][$playerId] ?? 0) - ($state['tricksWon'][$playerId] ?? 0);
                $choice = $bot->chooseCard($hand, $state['trick'] ?? [], $needed);

                $this->doPlayCard($roomId, $playerId, $choice['cardId'], $choice['excuseValue']);
            });
        } catch (HttpException $e) {
            // ne devrait pas arriver (le bot respecte les règles) : on trace sans faire échouer le job
            Log::warning("autoPlay {$roomId} : {$e->getMessage()}");
        }
    }

    /**
     * Fin du minuteur partagé d'un pli simultané : l'IA pose à l'aveugle pour tous les joueurs
     * vivants qui n'ont pas encore posé, puis on révèle et on résout le pli d'un coup.
     */
    private function autoPlaySimultaneous(string $roomId, Room $room, array $players, array $state): void
    {
        $alive   = $this->alivePlayers($players, $state['lives']);
        $startsAt = isset($state['turnStartsAt'])
            ? \Illuminate\Support\Carbon::createFromTimestampMs($state['turnStartsAt'])
            : null;

        foreach ($alive as $p) {
            $pid = $p['id'];
            if ($this->hasCommitted($state, $pid)) {
                continue; // a posé dans les temps
            }

            $hand = $state['hands'][$pid] ?? [];
            if (empty($hand)) {
                continue;
            }

            $isBot  = $room->players->firstWhere('id', (int) $pid)?->is_bot;
            $bot    = $isBot ? $this->bot->withMistakes((float) config('game.bot_mistake_rate', 0)) : $this->bot;
            $needed = ($state['announcements'][$pid] ?? 0) - ($state['tricksWon'][$pid] ?? 0);
            // pli caché : l'IA décide à l'aveugle, comme tout le monde en mode simultané
            $choice = $bot->chooseCard($hand, [], $needed);

            $this->log($roomId, $pid, 'turn_timeout', ['phase' => 'playing', 'simultaneous' => true]);
            $this->playTime->autoTurn($roomId, $pid, $startsAt);

            $this->appendPlay($state, $pid, $choice['cardId'], $choice['excuseValue']);
            broadcast(new CardCommitted($roomId, $pid, count($state['trick']), count($alive)));
        }

        $this->store->save($roomId, $state);

        if (count($state['trick']) >= count($alive)) {
            $this->resolveTrick($roomId, $state, $players, $alive);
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
    // playerView — état de la partie vu par un joueur
    // =========================================================================

    public function playerView(string $roomId, string $playerId): ?array
    {
        if (!$this->store->exists($roomId)) {
            return null; // partie lancée mais donneur pas encore désigné
        }

        $room    = Room::with('players')->findOrFail($roomId);
        $players = RoomPlayers::ordered($room);
        $state   = $this->store->get($roomId);
        $hands   = $state['hands'] ?? [];

        // Mode simultané, pli en cours : on NE révèle PAS la carte des autres (face cachée) tant que
        // le pli n'est pas complet. On garde la sienne visible. À la résolution, le pli est remis à zéro.
        $trick = $state['trick'] ?? [];
        if ($this->isSimultaneousPlay($state) && ($state['phase'] ?? null) === 'playing') {
            $trick = collect($trick)->map(fn($t) => (string) $t['playerId'] === (string) $playerId
                ? $t
                : ['playerId' => (string) $t['playerId'], 'card' => null, 'excuseValue' => null]
            )->values()->all();
        }

        return [
            'phase'              => $state['phase'],
            // mode « cartes simultanées » : le front masque/aligne l'UI (pas de « c'est à X de jouer »)
            'simultaneous'       => !empty($state['simultaneous']),
            'round'              => $state['round'],
            'dealerIndex'        => $state['dealerIndex'],
            'currentPlayerIndex' => $state['currentPlayerIndex'],
            'cardsPerPlayer'     => $state['cardsPerPlayer'],
            'playerIds'          => array_column($players, 'id'),
            'lives'              => $state['lives'],
            'startLives'         => $state['startLives'] ?? null,
            'announcements'      => (object) ($state['announcements'] ?? []),
            'tricksWon'          => $state['tricksWon'] ?? [],
            'trick'              => $trick,
            // écran de fin de manche (phase scoring) : bilan à réafficher après un refresh
            'lastResults'        => ($state['phase'] ?? null) === 'scoring' ? ($state['lastResults'] ?? []) : [],
            // les mains adverses restent cachées : seulement le nombre de cartes
            'handCounts'         => collect($players)->mapWithKeys(fn($p) => [$p['id'] => count($hands[$p['id']] ?? [])])->all(),
            // manche à 1 carte : on ne voit pas sa carte, mais celles des autres
            'myHand'             => $this->isBlindRound($state) ? [] : array_values($hands[$playerId] ?? []),
            'blindCards'         => (object) $this->visibleCards($state, $playerId),
            // minuteur du tour en cours (ms, horloge serveur) : l'anneau reprend au bon endroit après un refresh
            'turnStartsAt'       => $state['turnStartsAt'] ?? null,
            'turnDeadline'       => $state['turnDeadline'] ?? null,
            'serverNow'          => now()->getTimestampMs(),
            // arrêt voté : la manche en cours est la dernière
            'stopRequested'      => !empty($state['stopRequested']),
            // pause décidée par l'hôte (ms, horloge serveur), null si la partie tourne
            'pausedAt'           => $state['paused']['at'] ?? null,
            // tableau de partie (Tab) : manches jouées et début de partie (ms, horloge serveur)
            'startedAt'          => $state['startedAt'] ?? null,
            'history'            => collect($state['history'] ?? [])->map(fn ($h) => collect($h['results'] ?? [])->map(fn ($r) => [
                'id'             => (string) $r['id'],
                'announced'      => $r['announced'],
                'tricksWon'      => $r['tricksWon'],
                'livesLost'      => $r['livesLost'],
                'livesRemaining' => $r['lives'],
            ])->values()->all())->values()->all(),
        ];
    }

    // =========================================================================
    // start — désigne le donneur de la 1re manche (appelé par l'host à l'arrivée sur la table)
    // =========================================================================

    public function start(string $roomId): void
    {
        $room    = Room::with('players', 'game')->findOrFail($roomId);
        $players = RoomPlayers::ordered($room);
        $n       = count($players);
        $config  = config("tarot_africain.config.{$n}");

        if ($room->status->value === 'finished') {
            abort(409, 'La partie est terminée.');
        }
        if ($this->store->exists($roomId)) {
            abort(409, 'La partie est déjà en cours.');
        }

        if ($config === null) {
            abort(422, "Nombre de joueurs non supporté ({$n}). Il faut entre 3 et 5 joueurs.");
        }

        // vies au départ : réglage de l'hôte dans le lobby, sinon valeur par défaut du jeu
        $settings         = $room->gameSettings();
        $lives            = $settings['lives'] ?? $config['lives'];
        $dealerIndex      = random_int(0, $n - 1);
        $nextPlayerIndex  = ($dealerIndex + 1) % $n;

        $state = [
            'phase'               => 'dealing',
            // mode « cartes simultanées » (réglage d'hôte) : tout le monde pose en même temps.
            'simultaneous'        => (bool) ($settings['simultaneous'] ?? 0),
            'round'               => 1,
            'lives'               => collect($players)->mapWithKeys(fn($p) => [$p['id'] => $lives])->all(),
            'deck'                => $this->deck->fresh(),
            'hands'               => [],
            'trick'               => [],
            'announcements'       => [],
            'tricksWon'           => collect($players)->mapWithKeys(fn($p) => [$p['id'] => 0])->all(),
            'dealerIndex'         => $dealerIndex,
            'currentPlayerIndex'  => $nextPlayerIndex,
            'cardsPerPlayer'      => $config['startCards'],
            'startLives'          => $lives,
            'startedAt'           => now()->getTimestampMs(),
            // échéance du filet de distribution (cf. autoDeal)
            'dealAt'              => now()->getTimestampMs() + self::DEAL_TIMEOUT_SECONDS * 1000,
            // une entrée par manche terminée : base du bilan de fin de partie (courbes des vies, stats)
            'history'             => [],
        ];

        $this->store->persist($roomId, $state);
        $this->log($roomId, $players[$dealerIndex]['id'], 'dealer_set', ['dealerIndex' => $dealerIndex]);

        // chronomètre de jeu des joueurs présents (base des pièces d'or)
        $away = array_merge($this->presence->awayIds($roomId), $this->presence->autoplayIds($roomId));
        $this->playTime->startGame($roomId, array_diff(array_column($players, 'id'), $away));

        broadcast(new DealerSet($roomId, $dealerIndex, 1, $nextPlayerIndex, array_column($players, 'id'), $state['simultaneous']));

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

            // phase 'dealing' = distribution pas encore faite pour cette manche.
            if (($state['phase'] ?? null) === 'dealing') {
                $state['hands']         = $this->deck->deal($state['deck'], $players, $state['cardsPerPlayer'], $state['lives']);
                $state['announcements'] = [];
                $state['trick']         = [];
                $state['tricksWon']     = collect($players)->mapWithKeys(fn($p) => [$p['id'] => 0])->all();
                $state['phase']         = 'announcing';
                unset($state['dealAt']);

                // currentPlayerIndex = joueur après le dealer
                $state['currentPlayerIndex'] = $this->nextAliveIndex($state['dealerIndex'], $players, $state['lives']);

                $this->store->save($roomId, $state);

                $this->log($roomId, $callerId, 'cards_dealt', ['cardsPerPlayer' => $state['cardsPerPlayer']]);

                broadcast(new CardsDealt($roomId, $state['cardsPerPlayer']));

                $this->startTurn($roomId, $state);
                $state = $this->store->get($roomId);
            }

            return $this->isBlindRound($state) ? [] : ($state['hands'][$callerId] ?? []);
        });
    }

    /** Programme le filet de distribution de la manche $round (cf. DealTimeout). */
    private function scheduleDeal(string $roomId, int $round): void
    {
        DealTimeout::dispatch($roomId, $round)
            ->delay(now()->addSeconds(self::DEAL_TIMEOUT_SECONDS));
    }

    /**
     * Filet : la manche $round attend toujours sa distribution → le serveur distribue lui-même.
     * Sans effet si elle a déjà été distribuée, si la partie a avancé ou n'existe plus.
     */
    public function autoDeal(string $roomId, int $round): void
    {
        if (!Room::whereKey($roomId)->exists() || !$this->store->exists($roomId)) {
            return; // partie terminée ou room supprimée
        }

        $state = $this->store->get($roomId);
        if (($state['phase'] ?? null) !== 'dealing' || ($state['round'] ?? null) !== $round) {
            return; // déjà distribuée par un client
        }
        if (now()->getTimestampMs() < ($state['dealAt'] ?? PHP_INT_MAX)) {
            return; // pas encore l'heure (ex. file « sync » en test, qui exécute le job tout de suite)
        }

        // Aucun client n'a demandé sa main : signe que DealerSet n'est arrivé chez personne
        Log::warning("autoDeal {$roomId} : manche {$round} distribuée par le serveur, aucun client ne l'a demandée.");

        try {
            $this->deal($roomId, 'system');
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // un client distribue au même moment : rien à faire
        }
    }

    // =========================================================================
    // Manche à 1 carte (« blind ») : chacun voit la carte des autres, pas la sienne.
    // Après les annonces, toutes les cartes sont retournées au centre d'un coup ;
    // si l'Excuse en fait partie, son propriétaire choisit alors 0 ou 22 (phase 'excuse').
    // =========================================================================

    /** Manche à 1 carte, cartes encore en main (annonces pas terminées). */
    private function isBlindRound(array $state): bool
    {
        return ($state['cardsPerPlayer'] ?? null) === 1
            && ($state['phase'] ?? null) === 'announcing';
    }

    /** Cartes visibles par $playerId pendant les annonces d'une manche à 1 carte : celles des autres. */
    public function visibleCards(array $state, string $playerId): array
    {
        if (!$this->isBlindRound($state)) {
            return [];
        }

        return collect($state['hands'] ?? [])
            ->reject(fn($hand, $id) => (string) $id === $playerId || empty($hand))
            ->map(fn($hand) => array_values($hand)[0])
            ->all();
    }

    /**
     * Mode spectateur (réglage d'hôte « spectatorHands ») : les mains de tous les autres joueurs,
     * pour un joueur ÉLIMINÉ seulement. null si ce n'est pas permis. Manche à 1 carte pendant les
     * annonces : rien de plus (les cartes des autres sont déjà visibles, cf. visibleCards ; celle du
     * joueur suivi reste cachée, comme pour lui).
     *
     * @return array<string, array>|null
     */
    public function spectatorHands(Room $room, string $playerId): ?array
    {
        $state = $this->store->cached($room->id);
        if ($state === null || empty($room->gameSettings()['spectatorHands'])) {
            return null;
        }
        if (!array_key_exists($playerId, $state['lives'] ?? []) || ($state['lives'][$playerId] ?? 0) > 0) {
            return null; // seulement un joueur de la partie, et éliminé
        }
        if ($this->isBlindRound($state)) {
            return [];
        }

        return collect($state['hands'] ?? [])
            ->reject(fn($hand, $id) => (string) $id === $playerId)
            ->mapWithKeys(fn($hand, $id) => [(string) $id => array_values($hand)])
            ->all();
    }

    public function blindCards(string $roomId, string $playerId): array
    {
        $state = $this->store->cached($roomId);

        return $state === null ? [] : $this->visibleCards($state, $playerId);
    }

    /** Toutes les annonces sont faites : on retourne toutes les cartes au centre. */
    private function revealBlind(string $roomId, array $state, array $players, array $alive): void
    {
        // ordre de jeu habituel : à partir du joueur après le donneur
        $order = [];
        $idx   = $state['dealerIndex'];
        foreach ($alive as $_) {
            $idx     = $this->nextAliveIndex($idx, $players, $state['lives']);
            $order[] = $players[$idx]['id'];
        }

        $state['trick'] = [];
        foreach ($order as $id) {
            $card = array_values($state['hands'][$id] ?? [])[0] ?? null;
            if ($card !== null) {
                $state['trick'][] = ['playerId' => $id, 'card' => $card, 'excuseValue' => null];
            }
            $state['hands'][$id] = [];
        }

        $excuseOwner = collect($state['trick'])->first(fn($t) => $t['card']['value'] === null)['playerId'] ?? null;
        $this->log($roomId, 'system', 'blind_revealed', ['trick' => $state['trick']]);

        if ($excuseOwner === null) {
            $state['phase'] = 'playing';
            $this->store->save($roomId, $state);
            broadcast(new BlindRevealed($roomId, $state['trick'], null));
            $this->resolveTrick($roomId, $state, $players, $alive);
            return;
        }

        // le propriétaire de l'Excuse découvre sa carte et choisit sa valeur
        $state['phase']              = 'excuse';
        $state['currentPlayerIndex'] = collect($players)->search(fn($p) => $p['id'] === $excuseOwner);
        $this->store->save($roomId, $state);
        broadcast(new BlindRevealed($roomId, $state['trick'], $state['currentPlayerIndex']));
        $this->startTurn($roomId, $state);
    }

    private function doChooseBlindExcuse(string $roomId, string $playerId, ?int $excuseValue): void
    {
        $room    = Room::with('players')->findOrFail($roomId);
        $players = RoomPlayers::ordered($room);
        $state   = $this->store->get($roomId);

        if (!$this->assertCurrentPlayer($state, $players, $playerId)) {
            abort(400, "Ce n'est pas à vous de choisir la valeur de l'Excuse.");
        }
        if (!in_array($excuseValue, [0, 22], true)) {
            abort(400, "Choisissez la valeur de l'Excuse : 0 ou 22.");
        }

        foreach ($state['trick'] as &$play) {
            if ($play['playerId'] === $playerId && $play['card']['value'] === null) {
                $play['excuseValue'] = $excuseValue;
            }
        }
        unset($play);

        $state['phase'] = 'playing';
        $this->store->save($roomId, $state);
        $this->log($roomId, $playerId, 'excuse_chosen', ['excuseValue' => $excuseValue]);

        broadcast(new BlindRevealed($roomId, $state['trick'], null));

        $this->resolveTrick($roomId, $state, $players, $this->alivePlayers($players, $state['lives']));
    }

    // =========================================================================
    // announce
    // =========================================================================

    public function announce(string $roomId, string $playerId, int $count): bool
    {
        $ok = $this->lock->run($roomId, fn() => $this->doAnnounce($roomId, $playerId, $count));
        $this->playTime->humanAction($roomId, $playerId); // il joue lui-même : il est bien là

        return $ok;
    }

    private function doAnnounce(string $roomId, string $playerId, int $count): bool
    {
        $room    = Room::with('players')->findOrFail($roomId);
        $players = RoomPlayers::ordered($room);
        $state   = $this->store->get($roomId);
        $this->abortIfPaused($state);

        if (($state['phase'] ?? null) !== 'announcing') {
            abort(400, "Ce n'est pas le moment d'annoncer.");
        }

        if (!$this->assertCurrentPlayer($state, $players, $playerId)) {
            abort(400, "Ce n'est pas votre tour.");
        }

        if ($count < 0 || $count > $state['cardsPerPlayer']) {
            abort(400, "Annonce impossible : entre 0 et {$state['cardsPerPlayer']}.");
        }

        $alive          = $this->alivePlayers($players, $state['lives']);
        $totalAnnounced = array_sum($state['announcements']);
        $isLast         = (count($alive) - count($state['announcements'])) === 1;

        // Règle : le dernier ne peut pas compléter exactement le total
        if ($isLast && $count === $state['cardsPerPlayer'] - $totalAnnounced) {
            return false;
        }

        $state['announcements'][$playerId] = $count;
        $state['currentPlayerIndex']       = $this->nextAliveIndex(
            $state['currentPlayerIndex'], $players, $state['lives']
        );

        $this->store->save($roomId, $state);
        $this->log($roomId, $playerId, 'announced', ['count' => $count]);

        broadcast(new PlayerAnnounced($roomId, $playerId, $count, $state['currentPlayerIndex']));

        if (count($state['announcements']) === count($alive)) {
            $blind          = $this->isBlindRound($state);
            $state['phase'] = 'playing';
            $this->store->save($roomId, $state);
            broadcast(new AllPlayersAnnounced($roomId, $state['announcements']));

            if ($blind) {
                $this->revealBlind($roomId, $state, $players, $alive);
                return true;
            }

            // Mode simultané : minuteur partagé du 1er pli (tout le monde pose en même temps).
            if ($this->isSimultaneousPlay($state)) {
                $this->startTrick($roomId, $state, $alive);
                return true;
            }
        }

        // prochain annonceur, ou (fin des annonces en mode classique) 1er joueur du 1er pli
        $this->startTurn($roomId, $state);

        return true;
    }

    // =========================================================================
    // playCard
    // =========================================================================

    public function playCard(string $roomId, string $playerId, int $cardId, ?int $excuseValue): void
    {
        $this->lock->run($roomId, fn() => $this->doPlayCard($roomId, $playerId, $cardId, $excuseValue));
        $this->playTime->humanAction($roomId, $playerId);
    }

    private function doPlayCard(string $roomId, string $playerId, int $cardId, ?int $excuseValue): void
    {
        $room    = Room::with('players')->findOrFail($roomId);
        $players = RoomPlayers::ordered($room);
        $state   = $this->store->get($roomId);
        $this->abortIfPaused($state);

        // manche à 1 carte : après la révélation, le propriétaire de l'Excuse donne sa valeur
        if (($state['phase'] ?? null) === 'excuse') {
            $this->doChooseBlindExcuse($roomId, $playerId, $excuseValue);
            return;
        }

        if (($state['phase'] ?? null) !== 'playing') {
            abort(400, "Ce n'est pas le moment de jouer une carte.");
        }

        // Pli précédent encore affiché (2 s, comme chez les joueurs) : personne ne joue. Sans ce
        // garde, le gagnant pouvait entamer tout de suite et sa carte arrivait chez les autres en
        // plein affichage du pli : leur écran l'effaçait et redonnait la main au gagnant.
        if (config('tarot_africain.trick_display_guard') && now()->getPreciseTimestamp(3) < ($state['trickShownUntil'] ?? 0)) {
            abort(400, 'Le pli précédent est encore affiché.');
        }

        $alive = $this->alivePlayers($players, $state['lives']);

        // ───── Mode simultané : chacun pose quand il veut, face cachée, on révèle à la fin ─────
        if ($this->isSimultaneousPlay($state)) {
            abort_unless(($state['lives'][$playerId] ?? 0) > 0, 400, "Vous n'êtes plus en jeu.");
            abort_if($this->hasCommitted($state, $playerId), 400, 'Vous avez déjà posé une carte pour ce pli.');

            $card = $this->appendPlay($state, $playerId, $cardId, $excuseValue);
            $this->store->save($roomId, $state);
            $this->log($roomId, $playerId, 'card_committed', ['cardId' => $cardId]);

            // On ne révèle PAS la carte aux autres : juste le nombre de joueurs ayant posé.
            broadcast(new CardCommitted($roomId, $playerId, count($state['trick']), count($alive)));

            // Pli complet → on révèle tout d'un coup et on résout (pas de relance du minuteur partagé).
            if (count($state['trick']) >= count($alive)) {
                $this->resolveTrick($roomId, $state, $players, $alive);
                return;
            }

            // S'il ne reste que des IA/absents à poser, on raccourcit l'attente (cadence IA) au lieu
            // de laisser filer les 20 s du minuteur humain. Sinon on garde le minuteur en cours.
            if ($this->trickPaceId($roomId, $state, $alive) !== null) {
                $this->startTrick($roomId, $state, $alive);
            }
            return;
        }

        // ───── Mode classique : chacun son tour ─────
        if (!$this->assertCurrentPlayer($state, $players, $playerId)) {
            abort(400, "Ce n'est pas votre tour.");
        }

        $card        = $this->appendPlay($state, $playerId, $cardId, $excuseValue);
        $excuseValue = $card['value'] === null ? $excuseValue : null;
        $state['currentPlayerIndex'] = $this->nextAliveIndex(
            $state['currentPlayerIndex'], $players, $state['lives']
        );

        $this->store->save($roomId, $state);
        $this->log($roomId, $playerId, 'card_played', ['cardId' => $cardId, 'excuseValue' => $excuseValue]);

        broadcast(new CardPlayed($roomId, $playerId, $card, $excuseValue, $state['currentPlayerIndex']));

        // Pli incomplet — on attend les autres joueurs
        if (count($state['trick']) < count($alive)) {
            $this->startTurn($roomId, $state);
            return;
        }

        $this->resolveTrick($roomId, $state, $players, $alive);
    }

    // =========================================================================
    // resolveTrick — privé
    // =========================================================================

    private function resolveTrick(string $roomId, array $state, array $players, array $alive): void
    {
        $winnerId = $this->deck->resolveTrick($state['trick']);

        $state['tricksWon'][$winnerId] = ($state['tricksWon'][$winnerId] ?? 0) + 1;
        $state['currentPlayerIndex']   = collect($players)->search(fn($p) => $p['id'] === $winnerId);

        $trick       = $state['trick'];
        $state['trick'] = [];
        // affichage du pli chez les joueurs : on ne joue pas avant la fin (cf. doPlayCard). Marge de
        // 0,2 s : l'écran du joueur commence son affichage un peu après nous (temps de réception). En ms.
        $state['trickShownUntil'] = now()->getPreciseTimestamp(3) + max(0, config('tarot_africain.trick_display_seconds', 2) * 1000 - 200);

        // Persist DB à chaque fin de pli
        $this->store->persist($roomId, $state);
        $this->log($roomId, $winnerId, 'trick_resolved', ['trick' => $trick]);

        // On envoie le pli complet (joueur + carte + valeur d'Excuse) : en mode simultané, c'est
        // ici que les autres découvrent les cartes retournées d'un coup. Les `cards` nus restent
        // pour compatibilité (tas des plis gagnés côté front).
        broadcast(new TrickResolved(
            $roomId,
            $winnerId,
            collect($trick)->pluck('card')->all(),
            $this->publicTrick($trick),
        ));

        $handsLeft = collect($alive)->some(fn($p) => count($state['hands'][$p['id']] ?? []) > 0);

        if ($handsLeft) {
            $delay = config('tarot_africain.trick_display_seconds', 2);
            // Simultané : minuteur partagé du pli suivant (pas de « gagnant qui entame »).
            if ($this->isSimultaneousPlay($state)) {
                $this->startTrick($roomId, $state, $alive, $delay);
            } else {
                $this->startTurn($roomId, $state, $delay); // le gagnant entame
            }
            return;
        }

        $this->scoreRound($roomId, $state, $players);
    }

    // =========================================================================
    // scoreRound — privé
    // =========================================================================

    private function scoreRound(string $roomId, array $state, array $players): void
    {
        $played  = []; // joueurs encore en vie au début de la manche (historique)
        $results = collect($players)->map(function ($p) use (&$state, &$played, $roomId) {
            $announced  = $state['announcements'][$p['id']] ?? 0;
            $won        = $state['tricksWon'][$p['id']] ?? 0;
            $before     = $state['lives'][$p['id']] ?? 0;
            // on ne perd pas plus de vies qu'il n'en reste (sinon stats « vies perdues » faussées)
            $lost       = min($before, abs($announced - $won));
            $remaining  = $before - $lost;
            // abandon pendant la manche : éliminé à la fin de celle-ci (l'IA l'a terminée à sa place)
            if (!empty($state['abandoned'][$p['id']]) && $remaining > 0) {
                $lost      = $before;
                $remaining = 0;
            }

            $state['lives'][$p['id']] = $remaining;
            if ($before > 0) {
                $played[] = [
                    'id' => $p['id'], 'announced' => $announced, 'tricksWon' => $won, 'livesLost' => $lost, 'lives' => $remaining,
                    // abandon : vies retirées d'office, hors statistiques
                    'abandoned' => !empty($state['abandoned'][$p['id']]),
                ];
            }
            // manche d'élimination et écart à l'annonce : départagent les éliminés au classement final
            if ($before > 0 && $remaining === 0) {
                $this->playTime->close($roomId, $p['id']); // éliminé : son chronomètre s'arrête
                $state['eliminatedRound'][$p['id']] = $state['round'];
                $state['eliminationMiss'][$p['id']] = !empty($state['abandoned'][$p['id']])
                    ? self::ABANDON_MISS
                    : abs($announced - $won);
            }

            return [
                'id'              => $p['id'],
                'announced'       => $announced,
                'tricksWon'       => $won,
                'livesLost'       => $lost,
                'livesRemaining'  => $remaining,
            ];
        })->all();

        $state['history'][] = ['round' => $state['round'], 'cards' => $state['cardsPerPlayer'], 'results' => $played];

        $state['phase']        = 'scoring';
        $state['turnDeadline'] = null; // plus de minuteur jusqu'à la prochaine distribution

        // Persist DB à chaque fin de manche
        $this->store->persist($roomId, $state);
        $this->log($roomId, 'system', 'round_scored', ['results' => $results]);

        broadcast(new RoundScored($roomId, $results));

        $survivors = collect($players)->filter(fn($p) => ($state['lives'][$p['id']] ?? 0) > 0)->values();

        // ── Fin de partie ─────────────────────────────────────────────────
        if ($survivors->count() <= 1) {
            $this->finishGame($roomId, $state, $players);
            return;
        }

        // ── Arrêt voté pendant cette manche : la partie s'arrête ici ─────────
        if (!empty($state['stopRequested'])) {
            $this->finishGame($roomId, $state, $players, 'stopped');
            return;
        }

        // ── Fin de manche : on attend que l'host lance la suivante ─────────
        // (bouton « Manche suivante » → nextRound). Filet : si l'host ne clique pas
        // (parti, onglet fermé), la manche suivante démarre seule après un délai.
        $state['lastResults'] = $results;
        $this->store->persist($roomId, $state);

        $hostId = RoomPlayers::hostId($roomId);
        $delay  = $hostId !== null && $this->presence->isAway($roomId, $hostId)
            ? config('game.away_turn_seconds', 5)
            : config('tarot_africain.round_end_auto_seconds', 20);
        $this->scheduleNextRound($roomId, $state, $delay);
    }

    /**
     * Fin de partie : classement enregistré (stats, classements), état effacé, salon terminé.
     * $reason = 'stopped' si la partie a été arrêtée par un vote des joueurs.
     */
    private function finishGame(string $roomId, array $state, array $players, ?string $reason = null): void
    {
        $rankings  = $this->finalRankings($state, $players);
        $winnerIds = array_values(array_map(fn ($r) => $r['userId'], array_filter($rankings, fn ($r) => $r['isWinner'])));
        $survivors = array_values(array_map(fn ($p) => $p['id'], array_filter($players, fn ($p) => ($state['lives'][$p['id']] ?? 0) > 0)));

        $this->log($roomId, $winnerIds[0] ?? 'system', 'game_over', [
            'winnerId'  => $winnerIds[0] ?? null,
            'winnerIds' => $winnerIds,
            'survivors' => $survivors,
            'reason'    => $reason,
        ]);

        // résultats, bilan (relu tel quel par l'écran de fin : GET /rooms/{id}/summary), compteurs et succès
        $this->results->record($roomId, $rankings, TarotSummary::build($state, $players, $rankings, $reason));
        $this->store->forget($roomId);
        Room::whereKey($roomId)->update(['status' => 'finished', 'paused_at' => null]);

        broadcast(new GameOver($roomId, $winnerIds[0] ?? null, $survivors, $winnerIds, $reason));
    }

    /**
     * Classement final : les joueurs encore en vie d'abord (le plus de vies), puis les éliminés,
     * du dernier éliminé au premier ; éliminés à la même manche : le plus petit écart à son
     * annonce passe devant (abandon = dernier), égalité = ex aequo.
     * Gagnants : les joueurs en vie classés 1ers (plusieurs en cas d'égalité, ex. partie arrêtée) ;
     * si les derniers en vie sont éliminés à la même manche, les 1ers de ce départage.
     * Score = vies restantes.
     */
    private function finalRankings(array $state, array $players): array
    {
        $keys = [];
        foreach ($players as $p) {
            $lives = $state['lives'][$p['id']] ?? 0;
            // clés de même longueur : PHP compare d'abord la taille des tableaux
            $keys[$p['id']] = $lives > 0
                ? [1, $lives, 0]
                : [0, $state['eliminatedRound'][$p['id']] ?? 0, -($state['eliminationMiss'][$p['id']] ?? self::ABANDON_MISS)];
        }
        $ranks    = GameResults::ranks($keys);
        $anyAlive = collect($players)->contains(fn ($p) => ($state['lives'][$p['id']] ?? 0) > 0);

        return array_map(fn ($p) => [
            'userId'   => $p['id'],
            'rank'     => $ranks[$p['id']],
            'isWinner' => $ranks[$p['id']] === 1 && (!$anyAlive || ($state['lives'][$p['id']] ?? 0) > 0),
            'score'    => $state['lives'][$p['id']] ?? 0,
        ], $players);
    }

    // =========================================================================
    // Abandon définitif / arrêt voté (cf. App\Game\Support\Votes)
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
            $this->playTime->close($roomId, $playerId); // il garde le temps déjà joué
            $this->presence->setAway($roomId, $playerId, true);
            $this->presence->setAutoplay($roomId, $playerId, true); // l'IA joue ses tours sans attendre
            $this->log($roomId, $playerId, 'abandoned', ['phase' => $state['phase']]);

            $alive = ($state['lives'][$playerId] ?? 0) > 0;
            // pendant une manche : l'IA la termine, élimination au décompte (cf. scoreRound)
            $inRound = in_array($state['phase'] ?? null, self::TURN_PHASES, true);

            if ($alive && !$inRound) {
                // entre deux manches : éliminé tout de suite
                $state['lives'][$playerId]           = 0;
                $state['eliminatedRound'][$playerId] = $state['round'];
            } elseif ($alive) {
                $state['abandoned'][$playerId] = true;
            }
            $this->store->persist($roomId, $state);

            broadcast(new PlayerAbandoned($roomId, $playerId, $alive && !$inRound));
            broadcast(new PlayerPresenceChanged($roomId, $playerId, true));

            if ($alive && !$inRound && count($this->alivePlayers($players, $state['lives'])) <= 1) {
                $this->finishGame($roomId, $state, $players);
                return;
            }

            // c'est à lui de jouer : son tour passe tout de suite en version IA rapide
            if ($inRound && !$this->isPaused($state) && $this->currentPlayerId($roomId, $state) === $playerId) {
                $this->startTurn($roomId, $state);
            }
        });
    }

    /**
     * Arrêt voté : pendant une manche, on la termine (décompte des vies compris) puis la partie
     * s'arrête au lieu d'enchaîner (cf. scoreRound) ; entre deux manches, elle s'arrête tout de suite.
     */
    public function stop(string $roomId): void
    {
        $this->lock->run($roomId, function () use ($roomId) {
            if (!$this->store->exists($roomId)) {
                return; // déjà terminée
            }
            $room    = Room::with('players')->findOrFail($roomId);
            $players = RoomPlayers::ordered($room);
            $state   = $this->store->get($roomId);

            if (in_array($state['phase'] ?? null, self::TURN_PHASES, true)) {
                $state['stopRequested'] = true;
                $this->store->persist($roomId, $state);
                $this->log($roomId, 'system', 'stop_requested', ['round' => $state['round']]);
                return;
            }

            // ceux qui ont abandonné pendant la manche en cours sont éliminés
            foreach (array_keys(array_filter($state['abandoned'] ?? [])) as $id) {
                if (($state['lives'][$id] ?? 0) > 0) {
                    $state['lives'][$id]           = 0;
                    $state['eliminatedRound'][$id] = $state['round'];
                }
            }

            $this->finishGame($roomId, $state, $players, 'stopped');
        });
    }

    // =========================================================================
    // Pause / reprise par l'hôte (cf. RoomController::pause)
    // =========================================================================

    /**
     * Gèle la partie : le minuteur du tour (ou le lancement auto de la manche suivante) est
     * suspendu et son temps restant gardé dans $state['paused'] ; l'état est recopié en base
     * pour survivre à une longue pause (le cache expire au bout d'une heure).
     */
    public function pause(string $roomId): void
    {
        $this->lock->run($roomId, function () use ($roomId) {
            abort_unless($this->store->exists($roomId), 409, "La partie n'est pas en cours.");
            $state = $this->store->get($roomId);
            abort_if($this->isPaused($state), 409, 'La partie est déjà en pause.');
            // la distribution dure moins d'une seconde : on ne coupe pas au milieu
            abort_if(($state['phase'] ?? null) === 'dealing', 409, 'Distribution en cours, réessaie dans un instant.');

            $now       = now()->getTimestampMs();
            $remaining = null;
            if (in_array($state['phase'] ?? null, self::TURN_PHASES, true)) {
                [$state, $remaining] = $this->timer->freeze($state);
            } elseif (($state['phase'] ?? null) === 'scoring' && isset($state['nextRoundAt'])) {
                $remaining = max(0, $state['nextRoundAt'] - $now);
                unset($state['nextRoundAt']); // NextRoundTimeout déjà programmé : sans effet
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
                // le temps restant est rendu (au moins quelques secondes pour se remettre dans la partie) ;
                // un joueur absent garde son délai court : l'IA joue pour lui
                $this->startTurn($roomId, $state, 0, max($minMs, $remaining ?? 0));
            } elseif (($state['phase'] ?? null) === 'scoring') {
                $this->scheduleNextRound($roomId, $state, (int) ceil(max($minMs, $remaining ?? 0) / 1000));
            }
        });
    }

    /** Programme le démarrage automatique de la manche suivante (filet si l'host ne clique pas). */
    private function scheduleNextRound(string $roomId, array $state, int $seconds): void
    {
        $state['nextRoundAt'] = now()->getTimestampMs() + $seconds * 1000;
        $this->store->save($roomId, $state);

        // +1 s de marge, comme TurnTimeout : le job vérifie l'échéance avant d'agir
        NextRoundTimeout::dispatch($roomId, $state['round'])
            ->delay(now()->addMilliseconds($seconds * 1000 + 1000));
    }

    // =========================================================================
    // nextRound — l'host lance la manche suivante (ou le filet automatique)
    // =========================================================================

    /**
     * Passe de l'écran de fin de manche à la manche suivante.
     * $round = manche terminée visée : un double clic ou un job en retard ne relancent rien.
     * $auto  = appel du filet automatique : n'agit qu'une fois l'échéance nextRoundAt passée.
     */
    public function nextRound(string $roomId, int $round, bool $auto = false): void
    {
        // Filet automatique : 1re vérification sans verrou (comme autoPlay). En file « sync »,
        // le job s'exécute pendant l'action qui l'a programmé, verrou déjà pris → on sort tout de suite.
        if ($auto) {
            $cached = $this->store->cached($roomId);
            if (($cached['phase'] ?? null) !== 'scoring'
                || ($cached['round'] ?? null) !== $round
                || now()->getTimestampMs() < ($cached['nextRoundAt'] ?? PHP_INT_MAX)) {
                return;
            }
        }

        try {
            $this->doNextRound($roomId, $round, $auto);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            if (!$auto) {
                throw $e;
            }
            // une action est en cours : le clic de l'host ou un autre passage du filet s'en charge
        }
    }

    private function doNextRound(string $roomId, int $round, bool $auto): void
    {
        $this->lock->run($roomId, function () use ($roomId, $round, $auto) {
            if (!$this->store->exists($roomId)) {
                return; // partie terminée ou supprimée
            }
            $state = $this->store->get($roomId);

            if (($state['phase'] ?? null) !== 'scoring' || ($state['round'] ?? null) !== $round) {
                return; // déjà relancée
            }
            if ($this->isPaused($state)) {
                abort_unless($auto, 409, "La partie est en pause : reprends-la d'abord.");
                return;
            }
            if ($auto && now()->getTimestampMs() < ($state['nextRoundAt'] ?? PHP_INT_MAX)) {
                return; // pas encore l'heure (ex. file « sync » en test)
            }

            // Room supprimée entre-temps (plus personne de connecté → rooms:prune-empty) alors que
            // l'état de jeu n'est pas encore nettoyé : le filet auto n'a plus rien à relancer. Sans
            // ce garde, findOrFail levait une ModelNotFoundException qui faisait échouer le job.
            $room = Room::with('players')->find($roomId);
            if (!$room) {
                return;
            }
            $players  = RoomPlayers::ordered($room);
            $numAlive = count($this->alivePlayers($players, $state['lives']));
            $config   = config("tarot_africain.config.{$numAlive}");

            $state['cardsPerPlayer']     = $state['cardsPerPlayer'] === 1
                                               ? $config['startCards']
                                               : $state['cardsPerPlayer'] - 1;
            $state['round']++;
            $state['phase']              = 'dealing';
            $state['dealerIndex']        = $this->nextAliveIndex($state['dealerIndex'], $players, $state['lives']);
            $state['currentPlayerIndex'] = $this->nextAliveIndex($state['dealerIndex'], $players, $state['lives']);
            unset($state['lastResults'], $state['nextRoundAt']);
            $state['dealAt']             = now()->getTimestampMs() + self::DEAL_TIMEOUT_SECONDS * 1000;

            $this->store->persist($roomId, $state);
            $this->log($roomId, 'system', 'next_round', ['round' => $state['round'], 'auto' => $auto]);

            broadcast(new DealerSet(
                $roomId,
                $state['dealerIndex'],
                $state['round'],
                $state['currentPlayerIndex'],
                array_column($players, 'id'),
                $state['simultaneous'] ?? false,
            ));

            $this->scheduleDeal($roomId, $state['round']);
        });
    }

    // =========================================================================
    // Helpers
    // =========================================================================

}
