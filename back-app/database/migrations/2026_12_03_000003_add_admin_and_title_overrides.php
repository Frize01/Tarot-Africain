<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Administration :
 *  - users.is_admin : accès à l'interface d'administration (/admin) ;
 *  - titles.edited_at : titre modifié depuis l'interface → la synchronisation avec le code ne touche plus
 *    à son texte (le code garde la condition, la base a le dernier mot sur le texte) ;
 *  - titles.custom : titre créé depuis l'interface (n'existe qu'en base, attribué à la main).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('is_guest');
        });
        Schema::table('titles', function (Blueprint $table) {
            $table->boolean('custom')->default(false)->after('hidden');
            $table->timestamp('edited_at')->nullable()->after('custom');
        });
    }

    public function down(): void
    {
        Schema::table('titles', function (Blueprint $table) {
            $table->dropColumn(['custom', 'edited_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_admin');
        });
    }
};
