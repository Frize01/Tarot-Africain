<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Ajoute le jeu « Le Tonneau » au catalogue (table games) avec ses tags. Idempotent.
return new class extends Migration
{
    private const DESCRIPTION = 'Un jeu de bluff explosif pour 2 à 6 joueurs : le tonneau de poudre apparaît devant l’un de vous. Chacun choisit en secret 0 ou +1 ; le tonneau avance d’autant de crans… et explose devant celui où il s’arrête. Devine ce que vont jouer les autres et reste le dernier debout !';

    public function up(): void
    {
        DB::table('games')->updateOrInsert(
            ['slug' => 'le_tonneau'],
            [
                'name'        => 'Le Tonneau',
                'min_players' => 2,
                'max_players' => 6,
                'url'         => '/le_tonneau',
                'description' => self::DESCRIPTION,
                'updated_at'  => now(),
                'created_at'  => now(),
            ],
        );
        $gameId = DB::table('games')->where('slug', 'le_tonneau')->value('id');
        foreach (['Ambiance', 'Party Game'] as $name) {
            $tagId = DB::table('tags')->where('name', $name)->value('id');
            if (!$tagId) {
                $tagId = DB::table('tags')->insertGetId([
                    'name' => $name, 'color' => '#' . substr(md5($name), 0, 6), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('game_tags')->updateOrInsert(['game_id' => $gameId, 'tag_id' => $tagId], ['updated_at' => now(), 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        $gameId = DB::table('games')->where('slug', 'le_tonneau')->value('id');
        if ($gameId) {
            DB::table('game_tags')->where('game_id', $gameId)->delete();
            DB::table('games')->where('id', $gameId)->delete();
        }
    }
};
