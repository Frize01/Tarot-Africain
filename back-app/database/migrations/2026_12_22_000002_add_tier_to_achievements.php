<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Cache, DB, Schema};

/**
 * Blasons dessinés : achievements.icon devient la clé d'un emblème (front : assets/icons/emblem-<clé>.svg,
 * un emoji reste accepté), et achievements.tier le rang qui colore le liseré (bronze, silver, gold, mythic).
 * Les succès du code reçoivent les leurs à la prochaine recopie du catalogue ; ici, les succès spéciaux.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->string('tier', 10)->nullable()->after('icon');
        });

        DB::table('achievements')->where('code', 'special_beta_tester')->update(['icon' => 'phoenix', 'tier' => 'mythic']);
        DB::table('achievements')->where('custom', true)->where('icon', '🎖️')->update(['icon' => 'medal']); // emoji par défaut d'avant

        Cache::forget('rewards:catalog:v3');
    }

    public function down(): void
    {
        DB::table('achievements')->where('icon', 'medal')->where('custom', true)->update(['icon' => '🎖️']);
        Schema::table('achievements', function (Blueprint $table) {
            $table->dropColumn('tier');
        });
    }
};
