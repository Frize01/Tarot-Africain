<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Ajoute le jeu « Le Dernier Verre » au catalogue (table games). Idempotent : réexécutable sans doublon.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('games')->updateOrInsert(
            ['slug' => 'le_dernier_verre'],
            [
                'name'        => 'Le Dernier Verre',
                'min_players' => 2,
                'max_players' => 4,
                'url'         => '/le_dernier_verre',
                'description' => 'Un jeu de bluff et d’ivresse pour 2 à 4 joueurs : pose tes cartes en annonçant le rang imposé… ou mens ! Crie « Menteur ! » pour démasquer un bluff. Le perdant boit — et au dernier verre, c’est le coma. Reste le dernier debout pour gagner.',
                'updated_at'  => now(),
                'created_at'  => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('games')->where('slug', 'le_dernier_verre')->delete();
    }
};
