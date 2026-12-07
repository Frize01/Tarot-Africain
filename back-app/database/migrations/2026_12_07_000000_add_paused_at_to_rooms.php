<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * rooms.paused_at : partie mise en pause par l'hôte (null = elle tourne).
 * Une room en pause n'est pas supprimée quand tout le monde est parti (cf. rooms:prune-empty),
 * dans la limite de config('game.pause_max_days').
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable()->after('is_public');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('paused_at');
        });
    }
};
