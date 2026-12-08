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
 |  - partie en pause (rooms.paused_at) : gardée vide pendant config('game.pause_max_days') jours,
 |    puis supprimée comme une partie en cours.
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

            // partie mise en pause par l'hôte : gardée même vide, jusqu'à pause_max_days
            $pausedFresh = $room->paused_at !== null
                && $room->paused_at->gt(now()->subDays(config('game.pause_max_days', 7)));

            if (isset($busy[$room->id]) || $pausedFresh) {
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

/*
 | Reconstruit les compteurs (player_stats) à partir de l'historique (game_results + game_summaries),
 | puis attribue les succès qui manquent, partie par partie dans l'ordre chronologique
 | (date d'obtention = date de la partie). Sans risque : les succès déjà obtenus sont gardés.
 | À lancer une fois après le déploiement des compteurs / succès.
 */
Artisan::command('stats:rebuild', function (
    \App\Game\Support\GameResults $results,
    \App\Game\Support\GameSummaries $summaries,
    \App\Rewards\RewardEvaluator $rewards,
) {
    DB::table('player_stats')->delete();

    $rooms = DB::table('game_results')
        ->select('room_id', 'game_id', DB::raw('MIN(finished_at) as finished_at'))
        ->groupBy('room_id', 'game_id')
        ->orderBy('finished_at')
        ->get();

    foreach ($rooms as $room) {
        $at       = \Illuminate\Support\Carbon::parse($room->finished_at);
        $rankings = DB::table('game_results')->where('room_id', $room->room_id)->get()
            ->map(fn ($r) => ['userId' => (string) $r->user_id, 'rank' => $r->rank, 'isWinner' => (bool) $r->is_winner])
            ->all();

        DB::transaction(fn () => $results->applyStats($room->game_id, $rankings, $summaries->get($room->room_id), $at));
        $rewards->evaluateGame($room->room_id, $at);
    }

    $this->info(count($rooms) . ' partie(s) rejouée(s), ' . DB::table('player_stats')->count() . ' ligne(s) de compteurs.');
})->purpose("Reconstruit les compteurs des joueurs et attribue les succès à partir de l'historique");

/*
 | Titres attribués à la main (Title::make(…)->manual(), ou créés dans l'administration).
 |   php artisan titles:grant joueur@mail.fr pioneer
 |   php artisan titles:revoke joueur@mail.fr pioneer
 */
Artisan::command('titles:grant {email} {code}', function (\App\Rewards\TitleService $titles) {
    $user = User::where('email', $this->argument('email'))->where('is_guest', false)->first();
    if (!$user) {
        $this->error('Aucun joueur inscrit avec cet email.');
        return 1;
    }
    $added = $titles->grantByCode($user, $this->argument('code'));
    $this->info($added ? "Titre attribué à {$user->firstname}." : "{$user->firstname} avait déjà ce titre.");
})->purpose('Attribue un titre à un joueur');

Artisan::command('titles:revoke {email} {code}', function (\App\Rewards\TitleService $titles) {
    $user = User::where('email', $this->argument('email'))->first();
    if (!$user) {
        $this->error('Aucun joueur avec cet email.');
        return 1;
    }
    $removed = $titles->revokeByCode($user, $this->argument('code'));
    $this->info($removed ? "Titre retiré à {$user->firstname}." : "{$user->firstname} n'avait pas ce titre.");
})->purpose('Retire un titre à un joueur');

/* Éléments de personnalisation attribués à la main (ceux déclarés ->manual() ou en cadeau). */
Artisan::command('cosmetics:grant {email} {code}', function (\App\Cosmetics\CosmeticCatalog $catalog) {
    $user = User::where('email', $this->argument('email'))->first();
    if (!$user || !$catalog->get($this->argument('code'))) {
        $this->error(!$user ? 'Aucun joueur avec cet email.' : 'Élément inconnu (ex. hat.hautdeforme, color.or).');
        return 1;
    }
    $catalog->ensureSynced();
    $id    = \App\Models\Cosmetic::where('code', $this->argument('code'))->value('id');
    $added = DB::table('user_cosmetics')->insertOrIgnore(['user_id' => $user->id, 'cosmetic_id' => $id, 'granted_at' => now()]);
    $this->info($added ? "Élément attribué à {$user->firstname}." : "{$user->firstname} l'avait déjà.");
})->purpose('Attribue un élément de personnalisation à un joueur');

Artisan::command('cosmetics:revoke {email} {code}', function () {
    $user = User::where('email', $this->argument('email'))->first();
    $id   = \App\Models\Cosmetic::where('code', $this->argument('code'))->value('id');
    if (!$user || !$id) {
        $this->error('Joueur ou élément introuvable.');
        return 1;
    }
    $removed = DB::table('user_cosmetics')->where(['user_id' => $user->id, 'cosmetic_id' => $id])->delete();
    $this->info($removed ? "Élément retiré à {$user->firstname}." : "{$user->firstname} ne l'avait pas.");
})->purpose('Retire un élément de personnalisation attribué à la main');

/*
 | Accès à l'interface d'administration (/admin).
 |   php artisan users:admin moi@mail.fr            → admin
 |   php artisan users:admin moi@mail.fr --remove   → plus admin
 */
Artisan::command('users:admin {email} {--remove}', function () {
    $user = User::where('email', $this->argument('email'))->where('is_guest', false)->first();
    if (!$user) {
        $this->error('Aucun compte avec cet email.');
        return 1;
    }
    $user->forceFill(['is_admin' => !$this->option('remove')])->save();
    $this->info($user->is_admin ? "{$user->firstname} est admin." : "{$user->firstname} n'est plus admin.");
})->purpose("Donne (ou retire) l'accès à l'administration");
