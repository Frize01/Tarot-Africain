<?php

use App\Enums\RoomStatus;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 | Nettoyage des comptes invités abandonnés.
 | Chaque clic sur « Jouer en invité » crée un utilisateur. On supprime ceux qui :
 |  - sont inactifs depuis {days} jours (aucune session récente) ;
 |  - ne sont dans aucune room ;
 |  - n'ont aucun log ni résultat de partie (sinon la suppression en cascade effacerait
 |    des coups de l'historique et des classements).
 */
Artisan::command('guests:prune {--days=30} {--dry-run}', function () {
    $limit = now()->subDays((int) $this->option('days'));

    $query = User::query()
        ->where('is_guest', true)
        ->where('created_at', '<', $limit)
        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('room_player')->whereColumn('room_player.user_id', 'users.id'))
        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('logs')->whereColumn('logs.user_id', 'users.id'))
        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('game_results')->whereColumn('game_results.user_id', 'users.id'))
        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('sessions')
            ->whereColumn('sessions.user_id', 'users.id')
            ->where('sessions.last_activity', '>=', $limit->getTimestamp()));

    $count = $query->count();
    if ($this->option('dry-run')) {
        $this->info("{$count} invité(s) seraient supprimé(s).");
        return;
    }
    $query->delete();
    $this->info("{$count} invité(s) supprimé(s).");
})->purpose('Supprime les comptes invités inactifs et sans historique');

Schedule::command('guests:prune')->daily();

/*
 | Suppression des rooms que plus personne n'occupe.
 | On demande à Reverb la liste des canaux occupés : une room est « habitée » tant que
 | quelqu'un est abonné à l'un de ses canaux (lobby.{id}, table.{id} ou game.{id}).
 | Pour ne pas supprimer une room pendant un simple refresh / changement de page,
 | elle doit être vue vide à deux passages espacés d'au moins {grace} secondes.
 | Si Reverb ne répond pas, on ne supprime RIEN (on ne sait pas qui est connecté).
 |  - salon d'attente : joueurs détachés puis room supprimée (comme quand l'hôte ferme) ;
 |  - partie en cours : suppression douce (SoftDeletes) → l'historique reste en base
 |    et l'IA s'arrête (les jobs ne trouvent plus la room).
 */
Artisan::command('rooms:prune-empty {--grace=120} {--dry-run}', function () {
    if (config('broadcasting.default') !== 'reverb') {
        $this->warn('Broadcast ≠ reverb : impossible de savoir qui est connecté, rien à faire.');
        return;
    }

    try {
        // Reverb répond "channels": {…} s'il y a des canaux occupés, mais [] s'il n'y en a aucun :
        // getChannels() du SDK Pusher plante sur ce 2e cas (get_object_vars sur un tableau), donc
        // précisément quand plus personne n'est connecté → on lit la réponse brute, en tableau.
        $response = Broadcast::connection('reverb')->getPusher()->get('/channels', [], true);
        $occupied = array_keys((array) ($response['channels'] ?? []));
    } catch (\Throwable $e) {
        Log::warning('rooms:prune-empty : Reverb injoignable (' . $e->getMessage() . '), aucune suppression.');
        $this->error('Reverb injoignable, aucune suppression.');
        return;
    }

    // "presence-lobby.<id>" / "presence-table.<id>" / "game.<id>" → <id>
    $busy = [];
    foreach ($occupied as $name) {
        if (preg_match('/^(?:presence-|private-)?(?:lobby|table|game)\.(.+)$/', $name, $m)) {
            $busy[$m[1]] = true;
        }
    }

    $grace   = (int) $this->option('grace');
    $dryRun  = (bool) $this->option('dry-run');
    $deleted = 0;

    Room::whereIn('status', [RoomStatus::Waiting, RoomStatus::Ready, RoomStatus::Starting])
        ->where('created_at', '<', now()->subSeconds($grace))
        ->get()
        ->each(function (Room $room) use ($busy, $grace, $dryRun, &$deleted) {
            $key = "room:{$room->id}:empty_since";

            if (isset($busy[$room->id])) {
                Cache::forget($key);
                return;
            }

            $since = Cache::get($key);
            if ($since === null) {
                Cache::put($key, now()->timestamp, now()->addHour());
                return; // 1er constat : on attend un passage suivant
            }
            if (now()->timestamp - $since < $grace) {
                return;
            }

            if ($dryRun) {
                $this->line("[dry-run] {$room->code} ({$room->status->value}) serait supprimée.");
                return;
            }

            if ($room->status !== RoomStatus::Starting) {
                $room->players()->detach();
            }
            $room->delete();
            Cache::forget($key);
            $deleted++;
            Log::info("rooms:prune-empty : room {$room->code} ({$room->status->value}) supprimée, plus personne de connecté.");
        });

    $this->info("{$deleted} room(s) vide(s) supprimée(s).");
})->purpose('Supprime les rooms où plus aucun joueur n\'est connecté');

Schedule::command('rooms:prune-empty')->everyMinute()->withoutOverlapping();
