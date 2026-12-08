<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // IA ajoutée par l'hôte dans le lobby (compte invité jamais connecté, cf. App\Game\Support\Bots)
            $table->boolean('is_bot')->default(false)->after('is_guest');
        });

        // bots déjà créés par l'outil de dev (/dev/partie) : comptes invités au nom « (bot) »
        DB::table('users')->where('is_guest', true)->where('lastname', '(bot)')->update(['is_bot' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_bot');
        });
    }
};
