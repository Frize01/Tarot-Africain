<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * rooms.settings : réglages de la partie choisis par l'hôte dans le lobby (ex. { "lives": 5 }).
 * Les réglages possibles et leurs valeurs par défaut sont déclarés par chaque jeu
 * (config('<slug>.settings'), cf. Room::gameSettings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->json('settings')->nullable()->after('is_public');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('settings');
        });
    }
};
