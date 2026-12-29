<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Boutique :
 *  - cosmetics.price : prix en pièces d'or (null : pas en vente), réglé dans l'administration ;
 *  - cosmetic_purchases : éléments achetés par chaque joueur (un achat par élément, jamais remboursé).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cosmetics', function (Blueprint $table) {
            $table->unsignedInteger('price')->nullable()->after('palettes');
        });

        Schema::create('cosmetic_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cosmetic_id')->constrained()->cascadeOnDelete();
            // prix payé (le prix de l'élément peut changer ensuite)
            $table->unsignedInteger('price');
            $table->foreignId('gold_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'cosmetic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cosmetic_purchases');
        Schema::table('cosmetics', function (Blueprint $table) {
            $table->dropColumn('price');
        });
    }
};
