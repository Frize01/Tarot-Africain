<?php

namespace App\Game\Support;

use App\Models\{Room, User};
use Illuminate\Support\Facades\DB;

/**
 * IA assises à une table, communes à tous les jeux. Une IA est un compte invité marqué is_bot,
 * jamais connecté, réutilisé d'une room à l'autre (une par prénom). Pendant la partie, elle est
 * « absente » et passée en IA (Presence) : c'est l'IA du jeu qui joue ses tours.
 * Invitée → exclue des succès, classements, administration ; jamais présente → pas de pièces d'or.
 */
class Bots
{
    public const NAMES = ['Awa', 'Kofi', 'Nala', 'Issa', 'Amara', 'Tiémoko', 'Zola', 'Sékou'];

    public function __construct(private readonly Presence $presence) {}

    /** Compte de l'IA de ce prénom (créé au besoin). */
    public function account(string $name): User
    {
        // forceCreate : is_bot n'est volontairement pas « fillable » (jamais modifiable par une requête)
        return User::where('firstname', $name)->where('is_bot', true)->first()
            ?? User::forceCreate(['firstname' => $name, 'lastname' => '(bot)', 'is_guest' => true, 'is_bot' => true]);
    }

    /** Assied une IA à la première place libre du salon, sous un prénom pas encore pris. */
    public function addTo(Room $room): User
    {
        $taken = $room->players()->pluck('firstname')->all();
        $name  = collect(self::NAMES)->first(fn ($n) => !in_array($n, $taken, true)) ?? self::NAMES[0];
        $bot   = $this->account($name);

        $room->players()->attach($bot->id, [
            'position' => (int) $room->players()->max('position') + 1,
            'is_ready' => true,
            'is_host'  => false,
        ]);

        return $bot;
    }

    /** Retire une IA du salon ; les places suivantes remontent (positions 0..n-1 sans trou). */
    public function removeFrom(Room $room, User $bot): void
    {
        DB::transaction(function () use ($room, $bot) {
            $room->players()->detach($bot->id);
            $room->players()->orderBy('room_player.position')->get()
                ->each(fn (User $p, int $i) => $room->players()->updateExistingPivot($p->id, ['position' => $i]));
        });
    }

    /** IA du salon, dans l'ordre des places. */
    public function in(Room $room): array
    {
        return $room->players()->where('is_bot', true)->orderBy('room_player.position')->get()
            ->map(fn (User $u) => ['id' => $u->id, 'firstname' => $u->firstname])->all();
    }

    /** Lancement : les IA sont absentes et jouées par l'IA du jeu, dès le premier tour. */
    public function seat(Room $room): void
    {
        foreach ($room->players()->where('is_bot', true)->pluck('users.id') as $id) {
            $this->presence->setAway($room->id, (string) $id, true);
            $this->presence->setAutoplay($room->id, (string) $id, true);
        }
    }
}
