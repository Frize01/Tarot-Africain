<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Seuls les succès s'obtiennent ; ce qu'ils donnent (titres, cosmétiques) se règle dans l'administration :
 *  - achievement_title / achievement_cosmetic : ce que donne chaque succès ;
 *  - achievements.custom : succès spécial créé dans l'administration (pas de condition, attribué à la main) ;
 *  - un joueur a un titre / un cosmétique s'il a un succès qui le donne (plus de user_titles / user_cosmetics).
 *
 * Reprise de l'existant :
 *  - les liens décrits jusqu'ici dans le code (->unlocks(), ->unlockedBy()) sont recopiés ;
 *  - un titre ou un cosmétique sans succès (attribué à la main, créé dans l'administration) reçoit un
 *    succès spécial qui le donne ;
 *  - un joueur qui avait un titre / un cosmétique sans le succès qui le donne reçoit ce succès spécial.
 */
return new class extends Migration
{
    /** Titres déclarés dans le code jusqu'ici : code => [libellé, succès qui le donne, effet, description]. */
    private const CODE_TITLES = [
        'regular'        => ['Habitué de la table', 'regular', null],
        'invincible'     => ['En veine', 'invincible', null],
        'veteran'        => ['Vétéran', 'veteran', null],
        'legend'         => ['Légende vivante', 'legend', null],
        'ta_metronome'   => ['Le Métronome', 'ta_metronome', null],
        'ta_zero'        => ['Amateur de zéros', 'ta_zero', null],
        'ta_thread'      => ['Miraculé', 'ta_thread', null],
        'ta_phoenix'     => ['Le Phénix', 'ta_phoenix', null],
        'ta_untouchable' => ["L'Intouchable", 'ta_untouchable', null],
        'beta_tester'    => ["L'Immortel", null, 'flame', 'Réservé aux bêta-testeurs'],
    ];

    /** Cosmétiques débloqués par un succès jusqu'ici : code => [succès, valeur, palettes]. */
    private const CODE_COSMETICS = [
        'hat.hautdeforme' => ['veteran', 'hautdeforme', null, 'Haut-de-forme'],
        'color.or'        => ['legend', '#d4a72c', ['hat', 'outfit', 'accent'], 'Or'],
        'color.pourpre'   => ['invincible', '#5b2a6e', ['hat', 'outfit'], 'Pourpre royal'],
    ];

    public function up(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->boolean('custom')->default(false)->after('sort'); // succès spécial (administration)
        });
        Schema::create('achievement_title', function (Blueprint $table) {
            $table->foreignId('achievement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('title_id')->constrained()->cascadeOnDelete();
            $table->primary(['achievement_id', 'title_id']);
        });
        Schema::create('achievement_cosmetic', function (Blueprint $table) {
            $table->foreignId('achievement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cosmetic_id')->constrained()->cascadeOnDelete();
            $table->primary(['achievement_id', 'cosmetic_id']);
        });

        DB::transaction(function () {
            $this->copyTitleLinks();
            $this->copyCosmeticLinks();
        });

        Schema::table('titles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('achievement_id');
            $table->dropConstrainedForeignId('game_id');
        });
        Schema::table('titles', function (Blueprint $table) {
            $table->dropColumn(['description', 'hidden', 'custom']);
        });
        Schema::table('cosmetics', function (Blueprint $table) {
            $table->dropColumn(['achievement', 'manual']);
        });
        Schema::dropIfExists('user_titles');
        Schema::dropIfExists('user_cosmetics');
    }

    private function copyTitleLinks(): void
    {
        // titres du code absents (base neuve) : créés pour pouvoir être reliés
        $sort = 0;
        foreach (self::CODE_TITLES as $code => $t) {
            if (!DB::table('titles')->where('code', $code)->exists()) {
                DB::table('titles')->insert([
                    'code' => $code, 'label' => $t[0], 'effect' => $t[2], 'description' => $t[3] ?? null, 'sort' => $sort,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $sort++;
        }

        foreach (DB::table('titles')->get() as $title) {
            $achievementCode = self::CODE_TITLES[$title->code][1] ?? null;
            $achievementId   = $title->achievement_id
                ?? ($achievementCode ? $this->achievement($achievementCode, self::CODE_TITLES[$title->code][0]) : null)
                // titre sans succès (attribué à la main, créé dans l'administration) : succès spécial
                ?? $this->special("special_{$title->code}", $title->label, $title->description ?: "Donne le titre « {$title->label} »", (bool) $title->hidden);
            $this->link('achievement_title', 'title_id', $achievementId, $title->id);
        }

        // joueurs qui avaient un titre sans aucun succès qui le donne (attribué à la main)
        foreach (DB::table('user_titles')->get() as $ut) {
            $hasIt = DB::table('achievement_title as at')
                ->join('user_achievements as ua', 'ua.achievement_id', '=', 'at.achievement_id')
                ->where('at.title_id', $ut->title_id)->where('ua.user_id', $ut->user_id)->exists();
            if ($hasIt) {
                continue;
            }
            $title = DB::table('titles')->find($ut->title_id);
            $id    = $this->special("special_{$title->code}", $title->label, "Donne le titre « {$title->label} »", false);
            $this->link('achievement_title', 'title_id', $id, $title->id);
            $this->earn($ut->user_id, $id, $ut->room_id, $ut->earned_at);
        }
    }

    private function copyCosmeticLinks(): void
    {
        foreach (self::CODE_COSMETICS as $code => [$achievement, $value, $palettes, $label]) {
            if (!DB::table('cosmetics')->where('code', $code)->exists()) {
                DB::table('cosmetics')->insert([
                    'code' => $code, 'category' => strtok($code, '.'), 'label' => $label, 'value' => json_encode($value),
                    'palettes' => $palettes ? json_encode($palettes) : null, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        foreach (DB::table('cosmetics')->where(fn ($q) => $q->whereNotNull('achievement')->orWhere('manual', true)->orWhereIn('code', array_keys(self::CODE_COSMETICS)))->get() as $c) {
            $achievementCode = $c->achievement ?? self::CODE_COSMETICS[$c->code][0] ?? null;
            $id = $achievementCode && !$c->manual
                ? $this->achievement($achievementCode, $achievementCode)
                : $this->special('special_' . str_replace('.', '_', $c->code), $c->label, "Donne « {$c->label} »", false);
            $this->link('achievement_cosmetic', 'cosmetic_id', $id, $c->id);
        }

        foreach (DB::table('user_cosmetics')->get() as $uc) {
            $hasIt = DB::table('achievement_cosmetic as ac')
                ->join('user_achievements as ua', 'ua.achievement_id', '=', 'ac.achievement_id')
                ->where('ac.cosmetic_id', $uc->cosmetic_id)->where('ua.user_id', $uc->user_id)->exists();
            if ($hasIt) {
                continue;
            }
            $c  = DB::table('cosmetics')->find($uc->cosmetic_id);
            $id = $this->special('special_' . str_replace('.', '_', $c->code), $c->label, "Donne « {$c->label} »", false);
            $this->link('achievement_cosmetic', 'cosmetic_id', $id, $c->id);
            $this->earn($uc->user_id, $id, null, $uc->granted_at);
        }
    }

    /** Id d'un succès du code (créé s'il n'est pas encore en base : son texte sera repris du code). */
    private function achievement(string $code, string $label): int
    {
        return DB::table('achievements')->where('code', $code)->value('id')
            ?? DB::table('achievements')->insertGetId(['code' => $code, 'label' => $label, 'description' => '', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Id d'un succès spécial (créé s'il n'existe pas). */
    private function special(string $code, string $label, string $description, bool $hidden): int
    {
        return DB::table('achievements')->where('code', $code)->value('id')
            ?? DB::table('achievements')->insertGetId([
                'code' => $code, 'label' => $label, 'description' => $description, 'icon' => '🎖️',
                'hidden' => $hidden, 'custom' => true, 'sort' => 1000, 'created_at' => now(), 'updated_at' => now(),
            ]);
    }

    private function link(string $table, string $column, int $achievementId, int $id): void
    {
        DB::table($table)->insertOrIgnore(['achievement_id' => $achievementId, $column => $id]);
    }

    private function earn(int $userId, int $achievementId, ?string $roomId, ?string $at): void
    {
        DB::table('user_achievements')->insertOrIgnore([
            'user_id' => $userId, 'achievement_id' => $achievementId, 'room_id' => $roomId, 'earned_at' => $at ?? now(),
        ]);
    }

    /** Retour arrière de la structure seulement (les liens et succès spéciaux ne sont pas redéfaits). */
    public function down(): void
    {
        Schema::create('user_titles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('earned_at');
            $table->unique(['user_id', 'title_id']);
        });
        Schema::create('user_cosmetics', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cosmetic_id')->constrained()->cascadeOnDelete();
            $table->timestamp('granted_at');
            $table->primary(['user_id', 'cosmetic_id']);
        });
        Schema::table('cosmetics', function (Blueprint $table) {
            $table->string('achievement')->nullable();
            $table->boolean('manual')->default(false);
        });
        Schema::table('titles', function (Blueprint $table) {
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('achievement_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description')->nullable();
            $table->boolean('hidden')->default(false);
            $table->boolean('custom')->default(false);
        });
        Schema::dropIfExists('achievement_cosmetic');
        Schema::dropIfExists('achievement_title');
        Schema::table('achievements', function (Blueprint $table) {
            $table->dropColumn('custom');
        });
    }
};
