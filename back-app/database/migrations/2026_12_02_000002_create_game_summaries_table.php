<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bilan de fin de partie, commun à tous les jeux : calculé une seule fois par le moteur à la fin
 * de la partie (courbes, statistiques, distinctions), puis seulement relu (écran de fin, historique).
 * Le contenu de `data` est propre à chaque jeu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('room_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_summaries');
    }
};
