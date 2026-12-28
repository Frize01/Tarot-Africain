<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class TagSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tags = ['Famille', 'Jeux de Cartes', 'Rapide', 'Stratégie', 'Ambiance', 'Compétitif', 'Coopératif', 'Party Game', 'Jeu de Rôle', 'Jeu de Plateau'];

        foreach ($tags as $tag) {
            \App\Models\Tag::create(['name' => $tag, 'color' => '#' . substr(md5($tag), 0, 6)]);
        }

        $tagId = fn (string $name) => \App\Models\Tag::where('name', $name)->value('id');
        $gameId = fn (string $slug) => \App\Models\Game::where('slug', $slug)->value('id');

        // Tarot Africain (game_id 1) : Famille + Jeux de Cartes + Stratégie
        foreach (['Famille', 'Jeux de Cartes', 'Stratégie'] as $name) {
            \App\Models\GameTags::create(['game_id' => $gameId('tarot_africain'), 'tag_id' => $tagId($name)]);
        }

        // Le Dernier Verre (game_id 2) : Jeux de Cartes + Ambiance + Party Game
        foreach (['Jeux de Cartes', 'Ambiance', 'Party Game'] as $name) {
            \App\Models\GameTags::create(['game_id' => $gameId('le_dernier_verre'), 'tag_id' => $tagId($name)]);
        }

        // Le Tonneau (game_id 3) : Ambiance + Party Game
        foreach (['Ambiance', 'Party Game'] as $name) {
            \App\Models\GameTags::create(['game_id' => $gameId('le_tonneau'), 'tag_id' => $tagId($name)]);
        }
    }
}
