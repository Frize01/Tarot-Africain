<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Résultat de chaque joueur à la fin d'une partie, commun à tous les jeux :
 * historique et stats de « Mon compte », classements par jeu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_results', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rank');      // 1 = meilleur ; ex aequo = même rang
            $table->unsignedTinyInteger('players');   // nombre de joueurs de la partie
            $table->boolean('is_winner')->default(false);
            $table->integer('score')->nullable();     // propre au jeu (Tarot : vies restantes)
            $table->timestamp('finished_at');

            $table->unique(['room_id', 'user_id']);
            $table->index(['user_id', 'finished_at']);
            $table->index(['game_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_results');
    }
};
