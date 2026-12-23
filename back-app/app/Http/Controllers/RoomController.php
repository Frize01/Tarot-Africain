<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Enums\RoomStatus;
use App\Rewards\PlayerRewards;
use App\Game\GameRegistry;
use App\Game\Events\GameStarted;
use App\Game\Events\PlayerPresenceChanged;
use App\Game\Events\RoomSettingsUpdated;
use App\Game\Events\LobbyBotsChanged;
use App\Game\Events\PlayerKicked;
use App\Game\Events\HostChanged;
use App\Game\Events\RematchUpdated;
use App\Game\Support\{Bots, GameSummaries, Presence, RoomPlayers, Votes};
use App\Models\User;
use App\Models\GameLog;
use App\Models\GameResult;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use App\Models\Game;
use Illuminate\Support\Facades\DB;

/**
 * Salons et parties, communs à tous les jeux : création, lobby, lancement, reprise (state),
 * présence. Le moteur du jeu de la room est trouvé par GameRegistry ; les actions propres
 * à un jeu ont leur propre contrôleur (app/Games/<Jeu>/Http).
 */
class RoomController extends Controller
{
    public function __construct(
        private readonly GameRegistry $games,
        private readonly Presence $presence,
        private readonly Votes $votes,
        private readonly GameSummaries $summaries,
        private readonly \App\Game\Support\PlayTime $playTime,
        private readonly Bots $bots,
    ) {}


    public function getAvailableRooms(Game $game, Room $room = null) {
        if ($room && $room->exists) {
            if ($room->game_id !== $game->id) {
                return response()->json(['message' => 'Cette salle n\'appartient pas à ce jeu'], 404);
            }

            $room->load(['players', 'game']);
            return response()->json(array_merge($room->toArray(), [
                'players' => $this->publicPlayers($room),
            ]), 200);
        }

        $rooms = $game->rooms()
            ->where('is_public', true)
            ->where('status', 'waiting')
            ->with(['players', 'game'])
            ->get();

        // réglages en vigueur (ex. nombre de vies) : affichés dans la liste pour choisir son salon
        return response()->json($rooms->map(fn (Room $r) => array_merge($r->toArray(), [
            'players'        => $this->publicPlayers($r),
            'settings'       => $r->gameSettings(),
            'settingsSchema' => $r->settingsSchema(),
        ])), 200);
    }

    /**
     * Joueurs d'une room réduits à leurs champs publics. Ne sérialise JAMAIS un User brut
     * (qui exposerait email, is_admin, gold, dates…) : à utiliser partout où la liste des joueurs
     * sort de l'API côté lobby / salons publics. Les titres arrivent par ailleurs (canal présence).
     */
    private function publicPlayers(Room $room): array
    {
        return $room->players
            ->sortBy(fn ($u) => $u->pivot->position)
            ->values()
            ->map(fn ($u) => [
                'id'        => $u->id,
                'firstname' => $u->firstname,
                'lastname'  => $u->lastname,
                'position'  => (int) $u->pivot->position,
                'pivot'     => ['is_host' => (bool) $u->pivot->is_host],
                'is_bot'    => (bool) $u->is_bot,
                'is_guest'  => (bool) $u->is_guest,
                'look'      => $u->look,
            ])
            ->all();
    }

    public function makeRoomPublic(Request $request, Room $room) {
        if($room->status->value !== 'waiting') {
            return response()->json(['message' => 'Impossible de rendre la salle publique une fois la partie commencée'], 400);
        }
        // verifie que c'est le joueur host qui fait la requete
        $user = $request->user();
        $isHost = $room->players()->where('user_id', $user->id)->wherePivot('is_host', true)->exists();
        if (!$isHost) {
            return response()->json(['message' => 'Seul le host peut rendre la salle publique'], 403);
        }

        if($room->is_public) {
            return response()->json(['message' => 'La salle est déjà publique'], 400);
        }
        $room->update(['is_public' => true]);

        return response()->json(['message' => 'Salle rendue publique']);
    }

    /**
     * Retire le joueur des salons d'ATTENTE où il se trouvait (un seul lobby à la fois).
     * Surtout pas des parties en cours ou terminées : les joueurs y sont repérés par leur position,
     * en retirer un décale tout le monde (l'IA plantait sur « Undefined array key »)
     * et effacerait le joueur de l'historique. Une partie quittée continue avec l'IA à sa place.
     */
    private function leaveOtherLobbies(int $userId): void
    {
        DB::table('room_player')
            ->where('user_id', $userId)
            ->whereIn('room_id', Room::where('status', RoomStatus::Waiting)->select('id'))
            ->delete();
    }

    public function create(Request $request) {
        // jeu désigné par son slug ; game_id accepté pour l'ancien front (à retirer après déploiement)
        $request->validate([
            'game'    => 'required_without:game_id|string|exists:games,slug',
            'game_id' => 'required_without:game|integer|exists:games,id',
        ]);
        $game = $request->filled('game')
            ? Game::where('slug', $request->input('game'))->firstOrFail()
            : Game::findOrFail($request->input('game_id'));

        $user = $request->user();

        $this->leaveOtherLobbies($user->id);

        $room = Room::create([
            'code' => strtoupper(Str::random(6)),
            'status' => 'waiting',
            'game_id' => $game->id,
            'is_public' => $request->boolean('is_public', false),
        ]);

        $room->players()->attach($user->id, [
            'position' => 0,
            'is_ready' => true,
            'is_host' => true
        ]);

        return response()->json($room->load('players'), 201);
    }

    public function join(Request $request, Room $room) {
        if ($room->status->value !== 'waiting') {
            return response()->json(['message' => 'Partie déjà commencée'], 400);
        }

        $user = $request->user();

        // (le jeu est renvoyé : un code saisi peut être celui d'une partie d'un autre jeu)
        if ($room->players()->where('user_id', $user->id)->exists()) {
            return response()->json($this->lobbyPayload($room));
        }

        $room->loadMissing('game');
        if ($room->players()->count() >= $room->game->max_players) {
            return response()->json(['message' => 'Le salon est complet.'], 409);
        }

        $this->leaveOtherLobbies($user->id);

        $room->players()->attach($user->id, [
            'position' => $room->players()->count(),
            'is_ready' => false,
            'is_host' => false
        ]);

        return response()->json($this->lobbyPayload($room));
    }

    /** Salon tel que vu dans le lobby : joueurs, jeu, réglages en vigueur et réglages possibles. */
    private function lobbyPayload(Room $room): array
    {
        $room->load('players', 'game');

        return array_merge($room->toArray(), [
            'players'        => $this->publicPlayers($room),
            'settings'       => $room->gameSettings(),
            'settingsSchema' => $room->settingsSchema(),
        ]);
    }

    /** (hôte, dans le lobby) Change les réglages de la partie ; les autres joueurs les voient en direct. */
    public function updateSettings(Request $request, Room $room)
    {
        abort_unless($room->isHost($request->user()->id), 403, "Seul l'hôte peut changer les réglages.");
        abort_unless(in_array($room->status, [RoomStatus::Waiting, RoomStatus::Ready], true), 409, 'La partie est déjà lancée.');

        $schema = $room->settingsSchema();
        $data   = $request->validate(collect($schema)
            ->mapWithKeys(fn (array $rule, string $key) => [$key => ($rule['type'] ?? null) === 'choice'
                ? ['sometimes', 'string', Rule::in(array_column($rule['options'], 'value'))]
                : "sometimes|integer|between:{$rule['min']},{$rule['max']}"])
            ->all());
        $data   = collect($data)
            ->map(fn ($value, string $key) => ($schema[$key]['type'] ?? null) === 'choice' ? (string) $value : (int) $value)
            ->all();

        $room->update(['settings' => array_merge($room->gameSettings(), $data)]);
        $settings = $room->gameSettings();

        broadcast(new RoomSettingsUpdated($room->id, $settings));

        return response()->json(['settings' => $settings]);
    }

    /** (hôte, dans le lobby) Assied une IA à une place libre ; tout le salon la voit arriver. */
    public function addBot(Request $request, Room $room)
    {
        $this->assertHostInLobby($request, $room);
        $room->loadMissing('game');
        abort_if($room->players()->count() >= $room->game->max_players, 409, 'Le salon est complet.');

        $this->bots->addTo($room);
        $bots = $this->bots->in($room);
        broadcast(new LobbyBotsChanged($room->id, $bots));

        return response()->json(['bots' => $bots], 201);
    }

    /** (hôte, dans le lobby) Retire une IA du salon. */
    public function removeBot(Request $request, Room $room, User $bot)
    {
        $this->assertHostInLobby($request, $room);
        abort_unless($bot->is_bot && $room->players()->where('user_id', $bot->id)->exists(), 404, "Cette IA n'est pas dans le salon.");

        $this->bots->removeFrom($room, $bot);
        $bots = $this->bots->in($room);
        broadcast(new LobbyBotsChanged($room->id, $bots));

        return response()->json(['bots' => $bots]);
    }

    /** (hôte, dans le lobby) Expulse un joueur humain ; il est renvoyé de la page du salon. */
    public function kick(Request $request, Room $room, User $player)
    {
        $this->assertHostInLobby($request, $room);
        abort_if($player->id === $request->user()->id, 422, 'Tu ne peux pas t’expulser toi-même.');
        abort_if($player->is_bot, 422, 'Pour une IA, utilise le retrait d’IA.');
        abort_unless($room->players()->where('user_id', $player->id)->exists(), 404, "Ce joueur n'est pas dans le salon.");

        RoomPlayers::removeFromLobby($room, $player->id);
        broadcast(new PlayerKicked($room->id, $player->id));

        return response()->json(['message' => 'Joueur expulsé.']);
    }

    private function assertHostInLobby(Request $request, Room $room): void
    {
        abort_unless($room->isHost($request->user()->id), 403, "Seul l'hôte peut gérer les joueurs du salon.");
        abort_unless($room->status === RoomStatus::Waiting, 409, 'La partie est déjà lancée.');
    }

    public function start(Request $request, Room $room) {
        if (!$room->isHost($request->user()->id)) {
            return response()->json(['message' => 'Seul le host peut lancer la partie.'], 403);
        }

        $room->loadMissing('game');
        if (!$room->isReady()) {
            return response()->json([
                'message' => "Il faut au moins {$room->game->min_players} joueurs pour lancer la partie.",
            ], 422);
        }

        $room->update(['status' => 'starting']);
        // les IA du salon jouent leurs tours dès le premier (absentes + passées en IA)
        $this->bots->seat($room);

        broadcast(new GameStarted($room->id));
        $this->closeRematchOf($room);

        return response()->json(['message' => 'Le jeu commence !']);
    }

    public function destroy(Room $room, Request $request)
    {
        $user = $request->user();

        $isHost = $room->players()->where('user_id', $user->id)->wherePivot('is_host', true)->exists();
        if (!$isHost) {
            return response()->json(['message' => 'Seul le host peut détruire ce salon'], 403);
        }

        // Une partie lancée ne se détruit pas (ex. l'hôte qui quitte le lobby au moment du lancement)
        if ($room->status !== RoomStatus::Waiting) {
            return response()->json(['message' => 'La partie a déjà commencé.'], 409);
        }

        $room->players()->detach();
        $room->delete();
        $this->closeRematchOf($room);

        return response()->json(['message' => 'Le salon a été fermé avec succès.']);
    }

    /* -----------------------------------------------------------------------
     | Revanche (tous les jeux) : « Rejouer » à la fin d'une partie
     | Le salon terminé reste intact (bilan, résultats) ; la revanche est un nouveau salon, même jeu,
     | mêmes réglages et mêmes IA. Le premier qui clique le crée et en est l'hôte ; les suivants le
     | rejoignent. Les autres joueurs voient le bouton « Rejouer (x/y) » se mettre à jour en direct.
     * --------------------------------------------------------------------- */

    /** Revanche ouverte de la partie terminée $room (code, joueurs de la partie déjà dedans), ou null. */
    private function rematchInfo(Room $room): ?array
    {
        $rematch = $room->rematch_room_id ? Room::find($room->rematch_room_id) : null;
        if (!$rematch || $rematch->status !== RoomStatus::Waiting) {
            return null;
        }
        $humans = $room->players()->where('is_bot', false)->pluck('users.id');

        return [
            'code'   => $rematch->code,
            'joined' => $rematch->players()->whereIn('user_id', $humans)->count(),
            'total'  => $humans->count(),
        ];
    }

    /** La revanche $rematch n'est plus ouverte (lancée, fermée) : le bouton des parties d'origine se remet à zéro. */
    private function closeRematchOf(Room $rematch): void
    {
        Room::where('rematch_room_id', $rematch->id)->pluck('id')
            ->each(fn (string $id) => broadcast(new RematchUpdated($id, null)));
    }

    public function rematchStatus(Request $request, Room $room)
    {
        abort_unless($room->players()->where('user_id', $request->user()->id)->exists(), 403, "Vous ne faites pas partie de cette partie.");

        return response()->json(['rematch' => $this->rematchInfo($room)]);
    }

    /** « Rejouer » : crée la revanche (le premier) ou la rejoint ; renvoie son code, où le joueur part. */
    public function rematch(Request $request, Room $room)
    {
        $user = $request->user();
        abort_unless($room->players()->where('user_id', $user->id)->exists(), 403, "Vous ne faites pas partie de cette partie.");
        abort_unless($room->status === RoomStatus::Finished, 409, "La partie n'est pas terminée.");

        $botsChanged = null;
        $code = DB::transaction(function () use ($room, $user, &$botsChanged) {
            // deux clics en même temps : une seule revanche
            $locked  = Room::whereKey($room->id)->lockForUpdate()->firstOrFail();
            $rematch = $locked->rematch_room_id ? Room::find($locked->rematch_room_id) : null;

            if (!$rematch || $rematch->status !== RoomStatus::Waiting) {
                $this->leaveOtherLobbies($user->id);
                $rematch = Room::create([
                    'code'      => strtoupper(Str::random(6)),
                    'status'    => 'waiting',
                    'game_id'   => $locked->game_id,
                    'is_public' => $locked->is_public,
                    'settings'  => $locked->settings,
                ]);
                $rematch->players()->attach($user->id, ['position' => 0, 'is_ready' => true, 'is_host' => true]);
                // les mêmes IA, dans le même ordre
                $locked->players()->where('is_bot', true)->orderBy('room_player.position')->pluck('users.id')
                    ->each(fn (int $id, int $i) => $rematch->players()->attach($id, ['position' => $i + 1, 'is_ready' => true, 'is_host' => false]));
                $locked->update(['rematch_room_id' => $rematch->id]);

                return $rematch->code;
            }

            if ($rematch->players()->where('user_id', $user->id)->exists()) {
                return $rematch->code;
            }

            // salon plein : un joueur de la partie passe avant une IA
            $rematch->loadMissing('game');
            if ($rematch->players()->count() >= $rematch->game->max_players) {
                $bot = $rematch->players()->where('is_bot', true)->orderByDesc('room_player.position')->first();
                abort_unless($bot, 409, 'La revanche est complète.');
                $this->bots->removeFrom($rematch, $bot);
                $botsChanged = $rematch;
            }

            $this->leaveOtherLobbies($user->id);
            $rematch->players()->attach($user->id, ['position' => $rematch->players()->count(), 'is_ready' => false, 'is_host' => false]);

            return $rematch->code;
        });

        if ($botsChanged) {
            broadcast(new LobbyBotsChanged($botsChanged->id, $this->bots->in($botsChanged)));
        }
        $info = $this->rematchInfo($room->refresh());
        broadcast(new RematchUpdated($room->id, $info));

        return response()->json(['code' => $code, 'rematch' => $info]);
    }

    /* -----------------------------------------------------------------------
     | Partie en cours (tous les jeux)
     * --------------------------------------------------------------------- */

    /**
     * Où ce joueur doit-il être, maintenant, pour cette room ? Source de vérité serveur
     * du routage lobby↔table : le front interroge cet endpoint (montage, focus, reconnexion,
     * battement) et s'aligne dessus, au lieu de déduire la transition d'un event WebSocket
     * qui peut être manqué (PWA en arrière-plan, abonnement présence raté…).
     *
     * location :
     *   - gone       : la room n'existe plus (hôte a fermé le salon)
     *   - not_member : la room existe mais ce joueur n'en fait plus partie (expulsé)
     *   - lobby      : salon d'attente (waiting / ready)
     *   - game       : la partie est lancée ou en cours (starting + suite)
     *   - finished   : la partie est terminée (écran de bilan)
     *
     * Volontairement léger (pas de playerView) : appelé fréquemment. Reçoit le CODE de la room
     * en texte (pas de route-model-binding) pour répondre 200 même quand la room a disparu.
     */
    public function location(Request $request, string $code)
    {
        $room = Room::where('code', $code)->first();

        if (!$room) {
            return response()->json(['location' => 'gone', 'status' => null, 'code' => $code]);
        }

        $isMember = $room->players()->where('user_id', $request->user()->id)->exists();

        $location = match (true) {
            !$isMember                               => 'not_member',
            $room->status === RoomStatus::Finished   => 'finished',
            $room->status === RoomStatus::Waiting,
            $room->status === RoomStatus::Ready       => 'lobby',
            default                                   => 'game',
        };

        return response()->json([
            'location' => $location,
            'status'   => $room->status->value,
            'code'     => $room->code,
        ]);
    }

    /** Reprise après refresh : infos du salon + état de la partie vu par ce joueur (moteur du jeu). */
    public function state(Request $request, Room $room)
    {
        $userId = (string) $request->user()->id;
        $room->load('players', 'game');

        if (!$room->players->contains('id', (int) $userId)) {
            return response()->json(['message' => "Vous ne faites pas partie de cette partie."], 403);
        }

        return response()->json([
            'room'  => [
                'id'      => $room->id,
                'code'    => $room->code,
                'status'  => $room->status,
                'game'    => $room->game->slug,
                // réglages en vigueur (dont la pièce 3D) : la table les retrouve après un refresh
                'settings' => $room->gameSettings(),
                'players' => $room->players->sortBy(fn($u) => $u->pivot->position)->values()->map(fn($u) => [
                    'id'        => $u->id,
                    'firstname' => $u->firstname,
                    'lastname'  => $u->lastname,
                    'position'  => (int) $u->pivot->position,
                    'pivot'     => ['is_host' => (bool) $u->pivot->is_host],
                    // a abandonné la partie (définitif) : l'IA joue à sa place
                    'abandoned' => $u->pivot->abandoned_at !== null,
                    // IA ajoutée dans le lobby : jamais visée par un vote « passer en IA »
                    'isBot'     => (bool) $u->is_bot,
                    // apparence 3D choisie dans le miroir (null : personnage attribué selon le siège)
                    'look'      => $u->look,
                ]),
            ],
            'myId'  => (int) $userId,
            'state' => $this->games->forRoom($room)->playerView($room->id, $userId),
            // vote en cours (arrêter la partie, passer un absent en IA), null s'il n'y en a pas
            'vote'  => $this->votes->current($room->id),
            // partie terminée : résultat final (l'état de jeu est supprimé au GameOver)
            'gameOver' => $room->status === RoomStatus::Finished
                ? GameLog::where('room_id', $room->id)->where('action_type', 'game_over')->latest('id')->first()?->action_data
                : null,
        ]);
    }

    /** L'host arrive sur la table : le moteur du jeu initialise la partie. */
    public function initGame(Request $request, Room $room)
    {
        if (!$room->isHost($request->user()->id)) {
            return response()->json(['message' => 'Seul le host peut lancer la partie.'], 403);
        }

        $this->games->forRoom($room)->start($room->id);

        return response()->json(['message' => 'Partie initialisée']);
    }

    /* -----------------------------------------------------------------------
     | Présence (tous les jeux)
     | Un joueur signale qu'il a quitté l'écran de jeu (away) ou qu'il revient.
     | L'IA joue déjà ses tours via le minuteur ; ceci raccourcit son tour et sert à l'affichage.
     * --------------------------------------------------------------------- */

    public function getPresence(Request $request, Room $room)
    {
        return response()->json(['away' => $this->presence->awayIds($room->id)]);
    }

    public function setPresence(Request $request, Room $room)
    {
        $request->validate(['away' => 'required|boolean']);

        $userId = (string) $request->user()->id;

        // Le joueur doit faire partie de la room
        if (!$room->players()->where('user_id', $request->user()->id)->exists()) {
            return response()->json(['message' => "Vous ne faites pas partie de cette partie."], 403);
        }

        $away = $request->boolean('away');
        // abandon définitif : il ne peut plus reprendre la main
        if (!$away && RoomPlayers::isAbandoned($room->id, $userId)) {
            return response()->json(['message' => 'Vous avez abandonné cette partie.'], 409);
        }
        $set  = $this->presence->setAway($room->id, $userId, $away);

        broadcast(new PlayerPresenceChanged((string) $room->id, $userId, $away));

        // chronomètre de jeu (pièces d'or) : arrêté pendant l'absence, reprend au retour
        $away ? $this->playTime->stop((string) $room->id, $userId) : $this->playTime->resumePlayer((string) $room->id, $userId);

        if ($away) {
            $this->games->forRoomId($room->id)?->onPlayerAway((string) $room->id, $userId);
        }

        return response()->json(['away' => $set]);
    }

    /* -----------------------------------------------------------------------
     | Abandon et votes (tous les jeux)
     * --------------------------------------------------------------------- */

    /**
     * Bilan de fin de partie (courbes, stats, distinctions), calculé une fois par le moteur à la fin.
     * Réservé aux joueurs de la partie ; le salon peut déjà avoir été supprimé (suppression douce).
     */
    public function summary(Request $request, string $room)
    {
        $room   = Room::withTrashed()->findOrFail($room);
        $userId = $request->user()->id;
        // joueur encore à la table, ou qui a terminé la partie (historique de « Mon compte »)
        abort_unless(
            $room->players()->where('user_id', $userId)->exists()
                || GameResult::where('room_id', $room->id)->where('user_id', $userId)->exists(),
            403, "Vous ne faites pas partie de cette partie.",
        );

        $data = $this->summaries->get($room->id);
        abort_if($data === null, 404, "Pas encore de bilan pour cette partie.");

        // place de chaque joueur à la table (couleurs, quand le bilan est revu depuis l'historique)
        $data['seats'] = (object) $room->players()->get()
            ->mapWithKeys(fn ($p) => [(string) $p->id => (int) $p->pivot->position])->all();

        // succès obtenus pendant cette partie par le joueur qui demande
        $data['unlocked'] = app(PlayerRewards::class)->unlockedIn($room->id, $request->user());
        // mes pièces d'or gagnées pendant cette partie (null : moins d'une minute jouée)
        $data['gold'] = app(\App\Gold\PlayGold::class)->summaryFor($room->id, $request->user());

        return response()->json($data);
    }

    /** Abandon définitif (≠ quitter l'écran) : éliminé, plus de retour possible, ne vote plus. */
    public function abandon(Request $request, Room $room)
    {
        abort_unless($room->players()->where('user_id', $request->user()->id)->exists(), 403, "Vous ne faites pas partie de cette partie.");

        $userId = (string) $request->user()->id;
        $this->games->forRoom($room)->abandon($room->id, $userId);

        // l'hôte qui abandonne passe la main au joueur à sa gauche (suivant dans l'ordre de jeu)
        if ($room->isHost($userId) && ($newHost = RoomPlayers::passHost($room->id, $userId)) !== null) {
            broadcast(new HostChanged($room->id, $newHost));
        }

        return response()->json(['message' => 'Partie abandonnée.']);
    }

    /** Propose un vote : 'stop' (arrêter la partie) ou 'ai' (passer l'absent target en IA). */
    public function startVote(Request $request, Room $room)
    {
        $data = $request->validate([
            'type'   => 'required|in:' . implode(',', Votes::TYPES),
            'target' => 'required_if:type,ai|nullable',
        ]);

        $vote = $this->votes->start(
            $room,
            (string) $request->user()->id,
            $data['type'],
            isset($data['target']) ? (string) $data['target'] : null,
        );

        return response()->json(['vote' => $vote]);
    }

    public function castVote(Request $request, Room $room)
    {
        $data = $request->validate(['yes' => 'required|boolean']);

        return response()->json(['vote' => $this->votes->cast($room, (string) $request->user()->id, $data['yes'])]);
    }

    /* -----------------------------------------------------------------------
     | Pause (hôte uniquement) : la partie est gelée et reste reprenable, même si
     | tout le monde quitte, pendant config('game.pause_max_days') jours.
     * --------------------------------------------------------------------- */

    public function pause(Request $request, Room $room)
    {
        $this->assertHostOfRunningGame($request, $room);

        $this->games->forRoom($room)->pause($room->id);
        $room->update(['paused_at' => now()]);

        return response()->json(['message' => 'Partie en pause.']);
    }

    public function resume(Request $request, Room $room)
    {
        $this->assertHostOfRunningGame($request, $room);

        $this->games->forRoom($room)->resume($room->id);
        $room->update(['paused_at' => null]);

        return response()->json(['message' => 'Partie reprise.']);
    }

    private function assertHostOfRunningGame(Request $request, Room $room): void
    {
        abort_unless($room->isHost($request->user()->id), 403, "Seul l'hôte peut mettre la partie en pause ou la reprendre.");
        abort_unless($room->status === RoomStatus::Starting, 409, "La partie n'est pas en cours.");
    }

    /**
     * Parties en cours du joueur pour un jeu (fiche du jeu : « Reprendre ») : celles qu'il n'a pas
     * abandonnées, en pause ou non. Visible depuis n'importe quel appareil.
     */
    public function myRunningGames(Request $request, Game $game)
    {
        $rooms = $request->user()->rooms()
            ->where('game_id', $game->id)
            ->where('status', RoomStatus::Starting)
            ->wherePivotNull('abandoned_at')
            ->with('players')
            ->latest('rooms.updated_at')
            ->get();

        return response()->json($rooms->map(fn (Room $room) => [
            'id'       => $room->id,
            'code'     => $room->code,
            'pausedAt' => $room->paused_at?->toIso8601String(),
            'isHost'   => $room->isHost($request->user()->id),
            'settings' => $room->gameSettings(),
            'players'  => $room->players->sortBy(fn ($u) => $u->pivot->position)->pluck('firstname')->values(),
        ])->values());
    }
}
