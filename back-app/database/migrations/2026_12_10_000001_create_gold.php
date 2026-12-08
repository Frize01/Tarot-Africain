<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monnaie du site (pièces d'or) :
 *  - users.gold : solde actuel du joueur (lu partout sans recalcul) ;
 *  - gold_transactions : registre de chaque mouvement (gain de temps de jeu, bonus du jour, ajustement
 *    admin, plus tard achat) ; le solde est toujours mis à jour en même temps qu'une ligne y est ajoutée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('gold')->default(0)->after('look');
        });

        Schema::create('gold_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // positif = gain, négatif = dépense / retrait
            $table->integer('amount');
            // solde du joueur juste après ce mouvement (audit, historique lisible)
            $table->unsignedInteger('balance');
            // playtime, daily_bonus, admin, purchase… (App\Models\GoldTransaction)
            $table->string('reason', 32);
            // partie à l'origine du gain (null : ajustement admin, achat…)
            $table->foreignUuid('room_id')->nullable()->constrained()->nullOnDelete();
            // ajustement admin : qui et pourquoi
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            // plafond du jour : somme des gains d'un joueur depuis minuit
            $table->index(['user_id', 'created_at']);
            // une partie ne crédite qu'une fois chaque raison à un joueur (plusieurs NULL autorisés pour room_id)
            $table->unique(['user_id', 'room_id', 'reason']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gold_transactions');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('gold');
        });
    }
};
