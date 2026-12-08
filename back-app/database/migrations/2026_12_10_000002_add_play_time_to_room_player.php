<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chronomètre de jeu de chaque joueur dans une partie (App\Game\Support\PlayTime) : base du gain
 * de pièces d'or en fin de partie. Ne compte que le temps où le joueur joue vraiment (présent,
 * partie pas en pause, pas éliminé, pas remplacé par l'IA).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_player', function (Blueprint $table) {
            // secondes déjà comptées
            $table->unsignedInteger('play_seconds')->default(0)->after('abandoned_at');
            // chronomètre en marche depuis (null = arrêté)
            $table->timestamp('play_started_at')->nullable()->after('play_seconds');
            // tours d'affilée joués par l'IA alors qu'il était censé être là, et début du 1er
            $table->unsignedTinyInteger('play_auto_turns')->default(0)->after('play_started_at');
            $table->timestamp('play_auto_since')->nullable()->after('play_auto_turns');
            // chronomètre arrêté pour de bon (éliminé, fin de partie)
            $table->timestamp('play_closed_at')->nullable()->after('play_auto_since');
        });
    }

    public function down(): void
    {
        Schema::table('room_player', function (Blueprint $table) {
            $table->dropColumn(['play_seconds', 'play_started_at', 'play_auto_turns', 'play_auto_since', 'play_closed_at']);
        });
    }
};
