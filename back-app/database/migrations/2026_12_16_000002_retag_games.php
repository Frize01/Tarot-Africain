<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Étiquettes des jeux (table game_tags) :
 *  - Tarot Africain : « Rapide » → « Stratégie » (c'est un jeu de réflexion, pas de vitesse) ;
 *  - Le Dernier Verre : Jeux de Cartes + Ambiance + Party Game.
 * Idempotent (résout par slug/nom, pas d'id en dur) : réexécutable sans doublon.
 */
return new class extends Migration
{
    /** Id du tag par nom (créé au besoin, même couleur que le TagSeeder). */
    private function tagId(string $name): int
    {
        $id = DB::table('tags')->where('name', $name)->value('id');
        if ($id) {
            return (int) $id;
        }

        return (int) DB::table('tags')->insertGetId([
            'name'       => $name,
            'color'      => '#' . substr(md5($name), 0, 6),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function gameId(string $slug): ?int
    {
        return DB::table('games')->where('slug', $slug)->value('id');
    }

    private function link(int $gameId, int $tagId): void
    {
        DB::table('game_tags')->updateOrInsert(
            ['game_id' => $gameId, 'tag_id' => $tagId],
            ['updated_at' => now(), 'created_at' => now()],
        );
    }

    private function unlink(int $gameId, int $tagId): void
    {
        DB::table('game_tags')->where(['game_id' => $gameId, 'tag_id' => $tagId])->delete();
    }

    public function up(): void
    {
        // Tarot Africain : Rapide → Stratégie
        if ($tarot = $this->gameId('tarot_africain')) {
            $this->unlink($tarot, $this->tagId('Rapide'));
            $this->link($tarot, $this->tagId('Stratégie'));
        }

        // Le Dernier Verre : Jeux de Cartes + Ambiance + Party Game
        if ($ldv = $this->gameId('le_dernier_verre')) {
            foreach (['Jeux de Cartes', 'Ambiance', 'Party Game'] as $name) {
                $this->link($ldv, $this->tagId($name));
            }
        }
    }

    public function down(): void
    {
        // Tarot Africain : Stratégie → Rapide
        if ($tarot = $this->gameId('tarot_africain')) {
            $this->unlink($tarot, $this->tagId('Stratégie'));
            $this->link($tarot, $this->tagId('Rapide'));
        }

        // Le Dernier Verre : on retire ses étiquettes
        if ($ldv = $this->gameId('le_dernier_verre')) {
            foreach (['Jeux de Cartes', 'Ambiance', 'Party Game'] as $name) {
                $this->unlink($ldv, $this->tagId($name));
            }
        }
    }
};
