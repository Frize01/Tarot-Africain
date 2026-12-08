<?php

namespace App\Game\Support;

use App\Game\Events\VoteUpdated;
use App\Game\GameRegistry;
use App\Game\Jobs\VoteTimeout;
use App\Models\Room;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Votes en cours de partie, communs à tous les jeux :
 *  - 'stop' : arrêter la partie pour tout le monde, à la fin de la manche en cours (GameEngine::stop) ;
 *  - 'ai'   : passer un joueur absent en IA (Presence::setAutoplay) jusqu'à son retour.
 *
 * Règles :
 *  - n'importe quel joueur présent propose (il vote « oui » d'office) ; un seul vote à la fois ;
 *  - votants = joueurs présents au lancement (éliminés compris ; pas les absents, ni ceux qui ont
 *    abandonné, ni le joueur visé). La liste est figée : qui revient pendant le vote ne vote pas ;
 *  - majorité absolue des votants (plus de la moitié) ; le vote se termine dès qu'elle est atteinte
 *    ou devenue impossible, sinon au bout de config('game.vote_seconds') : pas de réponse = « non ».
 *
 * Le vote vit en cache (room:{id}:vote) ; chaque changement est diffusé par VoteUpdated.
 */
class Votes
{
    public const TYPES = ['stop', 'ai'];

    public function __construct(
        private readonly Presence $presence,
        private readonly GameStateStore $store,
        private readonly GameRegistry $games,
    ) {}

    private function key(string $roomId): string
    {
        return "room:{$roomId}:vote";
    }

    /** Vote en cours (null s'il n'y en a pas), avec l'heure serveur pour le compte à rebours. */
    public function current(string $roomId): ?array
    {
        $vote = Cache::get($this->key($roomId));

        return $vote ? $vote + ['serverNow' => now()->getTimestampMs()] : null;
    }

    private function locked(string $roomId, callable $fn): mixed
    {
        return Cache::lock("vote:{$roomId}", 10)->block(5, $fn);
    }

    public function start(Room $room, string $proposerId, string $type, ?string $targetId = null): array
    {
        abort_unless(in_array($type, self::TYPES, true), 422, 'Vote inconnu.');
        abort_unless($this->store->exists($room->id), 409, "La partie n'est pas en cours.");

        $vote = $this->locked($room->id, function () use ($room, $proposerId, $type, $targetId) {
            abort_if(Cache::has($this->key($room->id)), 409, 'Un vote est déjà en cours.');
            abort_if($type === 'stop' && !empty($this->store->cached($room->id)['stopRequested']), 409,
                "L'arrêt est déjà voté : la partie s'arrête à la fin de la manche.");

            $room->load('players');
            $members = $room->players->keyBy(fn ($u) => (string) $u->id);
            $isOut   = fn (string $id) => $members[$id]?->pivot->abandoned_at !== null;

            abort_unless($members->has($proposerId), 403, "Vous ne faites pas partie de cette partie.");
            abort_if($members[$proposerId]->is_bot, 403, 'Une IA ne vote pas.');
            abort_if($isOut($proposerId), 403, 'Vous avez abandonné cette partie.');

            if ($type === 'ai') {
                abort_unless($targetId !== null && $members->has($targetId), 422, 'Joueur inconnu.');
                abort_if($targetId === $proposerId, 422, 'Vous ne pouvez pas viser vous-même.');
                abort_if($members[$targetId]->is_bot, 422, "C'est déjà une IA.");
                abort_if($isOut($targetId), 422, 'Ce joueur a abandonné : l\'IA joue déjà à sa place.');
                abort_unless($this->presence->isAway($room->id, $targetId), 422, "Ce joueur est présent.");
                abort_if($this->presence->isAutoplay($room->id, $targetId), 422, "L'IA joue déjà à sa place.");
            }

            // votants : humains présents au lancement, sauf la cible (le proposant est forcément présent) ;
            // une IA du lobby ne vote jamais, même si sa marque « absente » a expiré du cache
            // (clés numériques → entiers en PHP : on repasse en chaînes, comme les ids reçus)
            $voters = $members->keys()->map(fn ($id) => (string) $id)
                ->filter(fn ($id) => $id !== $targetId && !$isOut($id) && !$members[$id]->is_bot
                    && ($id === $proposerId || !$this->presence->isAway($room->id, $id)))
                ->values()->all();

            $vote = [
                'id'           => (string) Str::uuid(),
                'type'         => $type,
                'targetId'     => $targetId,
                'targetName'   => $targetId ? $members[$targetId]->firstname : null,
                'proposerId'   => $proposerId,
                'proposerName' => $members[$proposerId]->firstname,
                'voters'       => $voters,
                'needed'       => intdiv(count($voters), 2) + 1,
                'yes'          => [$proposerId],
                'no'           => [],
                'status'       => 'pending',
                'endsAt'       => now()->getTimestampMs() + config('game.vote_seconds', 30) * 1000,
            ];

            return $this->settle($room->id, $vote);
        });

        // +1 s de marge : le job vérifie l'échéance avant d'agir (cf. TurnTimeout)
        if ($vote['status'] === 'pending') {
            VoteTimeout::dispatch($room->id, $vote['id'])
                ->delay(now()->addMilliseconds($vote['endsAt'] - now()->getTimestampMs() + 1000));
        }

        return $vote;
    }

    public function cast(Room $room, string $voterId, bool $yes): array
    {
        return $this->locked($room->id, function () use ($room, $voterId, $yes) {
            $vote = Cache::get($this->key($room->id));
            abort_if($vote === null, 404, "Aucun vote en cours.");
            abort_unless(in_array($voterId, $vote['voters'], true), 403, 'Vous ne participez pas à ce vote.');
            abort_if(in_array($voterId, [...$vote['yes'], ...$vote['no']], true), 409, 'Vous avez déjà voté.');

            $vote[$yes ? 'yes' : 'no'][] = $voterId;

            return $this->settle($room->id, $vote);
        });
    }

    /** Fin du temps de vote (job) : les votants qui n'ont pas répondu comptent « non ». */
    public function expire(string $roomId, string $voteId): void
    {
        // 1re vérification sans verrou : en file « sync » (tests), le job tourne pendant start()
        $vote = Cache::get($this->key($roomId));
        if (!$vote || $vote['id'] !== $voteId || now()->getTimestampMs() < $vote['endsAt']) {
            return;
        }

        $this->locked($roomId, function () use ($roomId, $voteId) {
            $vote = Cache::get($this->key($roomId));
            if ($vote && $vote['id'] === $voteId && now()->getTimestampMs() >= $vote['endsAt']) {
                $this->finish($roomId, $vote, 'failed');
            }
        });
    }

    /** Vote toujours ouvert après cette voix ? Sinon on le termine (majorité atteinte ou impossible). */
    private function settle(string $roomId, array $vote): array
    {
        $yes       = count($vote['yes']);
        $remaining = count($vote['voters']) - $yes - count($vote['no']);

        if ($yes >= $vote['needed']) {
            return $this->finish($roomId, $vote, 'passed');
        }
        if ($yes + $remaining < $vote['needed']) {
            return $this->finish($roomId, $vote, 'failed');
        }

        Cache::put($this->key($roomId), $vote, now()->addMinutes(5));
        broadcast(new VoteUpdated($roomId, $vote + ['serverNow' => now()->getTimestampMs()]));

        return $vote;
    }

    private function finish(string $roomId, array $vote, string $status): array
    {
        $vote['status'] = $status;
        Cache::forget($this->key($roomId));
        broadcast(new VoteUpdated($roomId, $vote + ['serverNow' => now()->getTimestampMs()]));

        if ($status === 'passed') {
            $this->apply($roomId, $vote);
        }

        return $vote;
    }

    private function apply(string $roomId, array $vote): void
    {
        $engine = $this->games->forRoomId($roomId);
        if ($engine === null) {
            return;
        }

        if ($vote['type'] === 'stop') {
            $engine->stop($roomId);
            return;
        }

        // 'ai' : seulement s'il est toujours absent (revenu pendant le vote → rien à faire)
        if ($this->presence->isAway($roomId, $vote['targetId'])) {
            $this->presence->setAutoplay($roomId, $vote['targetId'], true);
            $engine->onPlayerAway($roomId, $vote['targetId']); // relance son tour en cours, version rapide
        }
    }
}
