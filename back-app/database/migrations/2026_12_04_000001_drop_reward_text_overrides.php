<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le texte des succès et des titres du code ne se modifie plus dans l'administration : le code est
 * la seule source (recopié en base à chaque changement). Seuls les titres créés dans l'administration
 * (titles.custom) y sont modifiables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
        Schema::table('titles', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }

    public function down(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('sort');
        });
        Schema::table('titles', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('custom');
        });
    }
};
