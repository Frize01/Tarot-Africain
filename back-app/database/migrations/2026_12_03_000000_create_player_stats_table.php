<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compteurs par joueur et par jeu, mis à jour une fois à chaque fin de partie
 * (cf. App\Game\Support\PlayerStats) : stats de « Mon compte », classements et succès les lisent
 * directement au lieu de recalculer tout l'historique (game_results).
 * Commande `stats:rebuild` : reconstruit tout à partir de l'historique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('played')->default(0);
            $table->unsignedInteger('wins')->default(0);
            $table->unsignedInteger('current_streak')->default(0); // victoires d'affilée en cours
            $table->unsignedInteger('best_streak')->default(0);
            $table->json('counters')->nullable();                  // cumuls propres au jeu (Tarot : manches parfaites, plis…)
            $table->timestamp('last_played_at')->nullable();

            $table->unique(['user_id', 'game_id']);
            $table->index(['game_id', 'wins']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_stats');
    }
};
