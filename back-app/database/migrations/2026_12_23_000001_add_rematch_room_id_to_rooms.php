<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revanche : une partie terminée garde le salon de sa revanche (« Rejouer », cf. RoomController::rematch).
 * Pas de clé étrangère : le salon de revanche peut être fermé (supprimé) par son hôte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->uuid('rematch_room_id')->nullable()->after('settings');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('rematch_room_id');
        });
    }
};
