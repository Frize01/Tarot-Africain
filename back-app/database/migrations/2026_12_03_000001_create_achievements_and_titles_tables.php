<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Succès et titres. Le catalogue (libellés, icônes, objectifs) est décrit dans
 * App\Rewards (GeneralRewards + un RewardSet par jeu) et recopié ici automatiquement (RewardCatalog::sync) ;
 * les conditions restent dans le code. game_id vide = succès / titre commun à tous les jeux.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievements', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();              // lien stable avec les conditions (code)
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label');
            $table->string('description');
            $table->string('icon', 16)->nullable();
            $table->boolean('hidden')->default(false);         // succès secret : décrit seulement une fois obtenu
            $table->unsignedInteger('goal')->nullable();       // objectif chiffré (progression « 7 / 10 »)
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('user_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('achievement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained()->nullOnDelete(); // partie où il a été obtenu
            $table->timestamp('earned_at');

            $table->unique(['user_id', 'achievement_id']);
            $table->index(['room_id', 'user_id']);
        });

        Schema::create('titles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label');
            $table->foreignId('achievement_id')->nullable()->constrained()->nullOnDelete(); // succès qui le débloque
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('user_titles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('earned_at');

            $table->unique(['user_id', 'title_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            // titre affiché à côté du pseudo (choisi parmi les titres obtenus)
            $table->foreignId('active_title_id')->nullable()->after('is_guest')->constrained('titles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_title_id');
        });
        Schema::dropIfExists('user_titles');
        Schema::dropIfExists('titles');
        Schema::dropIfExists('user_achievements');
        Schema::dropIfExists('achievements');
    }
};
