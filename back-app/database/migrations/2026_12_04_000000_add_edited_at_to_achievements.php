<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * achievements.edited_at : succès dont le texte (nom, description, icône, secret) a été modifié depuis
 * l'administration → la synchronisation avec le code n'y touche plus (même règle que titles.edited_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('sort');
        });
    }

    public function down(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }
};
