<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Description du Dernier Verre : le coma n'arrive pas « au dernier verre », c'est un risque qui
// grandit à chaque verre bu (tirage verres / maxDrunk, cf. LeDernierVerreEngine).
return new class extends Migration
{
    private const BEFORE = 'Un jeu de bluff et d’ivresse pour 2 à 4 joueurs : pose tes cartes en annonçant le rang imposé… ou mens ! Crie « Menteur ! » pour démasquer un bluff. Le perdant boit — et au dernier verre, c’est le coma. Reste le dernier debout pour gagner.';

    private const AFTER = 'Un jeu de bluff et d’ivresse pour 2 à 4 joueurs : pose tes cartes en annonçant le rang imposé… ou mens ! Crie « Menteur ! » pour démasquer un bluff. Le perdant boit, et à chaque verre le risque de tomber dans le coma grimpe. Reste le dernier debout pour gagner.';

    public function up(): void
    {
        DB::table('games')->where('slug', 'le_dernier_verre')->update(['description' => self::AFTER, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('games')->where('slug', 'le_dernier_verre')->update(['description' => self::BEFORE, 'updated_at' => now()]);
    }
};
