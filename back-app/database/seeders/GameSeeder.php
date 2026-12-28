<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class GameSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        \App\Models\Game::create([
            'id' => 2,
            'name' => 'Le Dernier Verre',
            'slug' => 'le_dernier_verre',
            'min_players' => 2,
            'max_players' => 4,
            'url' => '/le_dernier_verre',
            'description' => 'Un jeu de bluff et d’ivresse pour 2 à 4 joueurs : pose tes cartes en annonçant le rang imposé… ou mens ! Crie « Menteur ! » pour démasquer un bluff. Le perdant boit, et à chaque verre le risque de tomber dans le coma grimpe. Reste le dernier debout pour gagner.'
        ]);

        \App\Models\Game::create([
            'id' => 3,
            'name' => 'Le Tonneau',
            'slug' => 'le_tonneau',
            'min_players' => 2,
            'max_players' => 6,
            'url' => '/le_tonneau',
            'description' => 'Un jeu de bluff explosif pour 2 à 6 joueurs : le tonneau de poudre apparaît devant l’un de vous. Chacun choisit en secret 0 ou +1 ; le tonneau avance d’autant de crans… et explose devant celui où il s’arrête. Devine ce que vont jouer les autres et reste le dernier debout !'
        ]);

        \App\Models\Game::create([
            'id' => 1,
            'name' => 'Tarot Africain',
            'slug' => 'tarot_africain',
            'min_players' => 3,
            'max_players' => 5,
            'url' => '/tarot_africain',
            'description' => 'Un jeu d’atouts pour 3 à 5 joueurs : annoncez vos plis, gérez vos vies et adaptez votre stratégie à chaque manche. Prédisez, bluffez, et restez le dernier en lice pour gagner la partie !'
        ]);


    }
}
