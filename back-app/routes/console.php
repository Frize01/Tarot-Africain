<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 | Nettoyage des comptes invités abandonnés.
 | Chaque clic sur « Jouer en invité » crée un utilisateur. On supprime ceux qui :
 |  - sont inactifs depuis {days} jours (aucune session récente) ;
 |  - ne sont dans aucune room ;
 |  - n'ont aucun log de partie (sinon la suppression en cascade effacerait des coups
 |    de l'historique des autres joueurs).
 */
Artisan::command('guests:prune {--days=30} {--dry-run}', function () {
    $limit = now()->subDays((int) $this->option('days'));

    $query = User::query()
        ->where('is_guest', true)
        ->where('created_at', '<', $limit)
        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('room_player')->whereColumn('room_player.user_id', 'users.id'))
        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('logs')->whereColumn('logs.user_id', 'users.id'))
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
