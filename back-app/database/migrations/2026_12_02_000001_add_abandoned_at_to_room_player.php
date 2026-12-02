<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Abandon définitif d'une partie (≠ quitter l'écran, qui laisse la partie reprenable) :
 * l'IA joue à sa place jusqu'à son élimination, il ne vote plus et ne peut plus revenir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_player', function (Blueprint $table) {
            $table->timestamp('abandoned_at')->nullable()->after('is_host');
        });
    }

    public function down(): void
    {
        Schema::table('room_player', function (Blueprint $table) {
            $table->dropColumn('abandoned_at');
        });
    }
};
