<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalogue des éléments de personnalisation (recopié depuis App\Cosmetics\Catalog) et
 * éléments attribués à la main aux joueurs. Ceux qui viennent d'un succès se déduisent de
 * user_achievements : pas besoin de les recopier ici.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cosmetics', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();      // catégorie.identifiant (hat.feutre, color.or)
            $table->string('category');
            $table->string('label');
            $table->json('value');                  // valeur stockée dans users.look
            $table->json('palettes')->nullable();   // couleurs : palettes où elle est proposée
            $table->string('achievement')->nullable(); // code du succès qui le débloque
            $table->boolean('manual')->default(false); // attribué uniquement à la main
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('user_cosmetics', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cosmetic_id')->constrained()->cascadeOnDelete();
            $table->timestamp('granted_at');
            $table->primary(['user_id', 'cosmetic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_cosmetics');
        Schema::dropIfExists('cosmetics');
    }
};
