<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apparence du personnage 3D choisie dans le miroir de la crypte (cf. App\Cosmetics\AvatarLook).
 * null = jamais personnalisée : le front attribue alors un personnage selon le siège.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('look')->nullable()->after('active_title_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('look');
        });
    }
};
