<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Titres sans succès (cf. AchievementSet::titles()) : obtenus par leur propre condition,
 * ou attribués à la main (php artisan titles:grant).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('titles', function (Blueprint $table) {
            $table->string('description')->nullable()->after('label'); // comment l'obtenir (titre seul)
            $table->boolean('hidden')->default(false)->after('description');
        });
        Schema::table('user_titles', function (Blueprint $table) {
            // partie où il a été obtenu (écran de fin) ; vide si attribué à la main
            $table->foreignUuid('room_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_titles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_id');
        });
        Schema::table('titles', function (Blueprint $table) {
            $table->dropColumn(['description', 'hidden']);
        });
    }
};
