<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{Cache, DB};

/**
 * Tri des succès et des titres : on ne garde pour l'instant que
 *  - succès : Baptême du feu, Habitué, Vétéran, Légende (code) et L'Immortel (succès spécial) ;
 *  - titres : L'Immortel, Vétéran, Légende vivante.
 *
 * Les succès retirés du code sont supprimés avec ce que les joueurs en avaient obtenu (cascade) ;
 * les titres retirés aussi (le titre affiché d'un joueur repasse à aucun : nullOnDelete).
 * « Pourpre royal » était donné par Invincible : il passe à Habitué pour rester à débloquer.
 */
return new class extends Migration
{
    private const ACHIEVEMENTS = [
        'first_game', 'invincible',
        'ta_metronome', 'ta_zero', 'ta_tricks', 'ta_grace', 'ta_thread', 'ta_phoenix', 'ta_full_table', 'ta_untouchable',
    ];

    private const TITLES = ['regular', 'invincible', 'ta_metronome', 'ta_zero', 'ta_thread', 'ta_phoenix', 'ta_untouchable'];

    public function up(): void
    {
        DB::transaction(function () {
            $pourpre = DB::table('cosmetics')->where('code', 'color.pourpre')->value('id');
            $regular = DB::table('achievements')->where('code', 'regular')->value('id');
            if ($pourpre && $regular) {
                DB::table('achievement_cosmetic')->insertOrIgnore(['achievement_id' => $regular, 'cosmetic_id' => $pourpre]);
            }

            DB::table('titles')->whereIn('code', self::TITLES)->delete();
            DB::table('achievements')->whereIn('code', self::ACHIEVEMENTS)->where('custom', false)->delete();
        });

        Cache::forget('rewards:catalog:v3'); // le catalogue est recopié en base à la prochaine lecture
    }

    /** Pas de retour arrière : les succès obtenus sont perdus (le code des succès est dans l'historique git). */
    public function down(): void {}
};
