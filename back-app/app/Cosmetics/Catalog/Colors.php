<?php

namespace App\Cosmetics\Catalog;

use App\Cosmetics\{Cosmetic, CosmeticSet};

/**
 * Couleurs nommées et les palettes où elles sont proposées :
 *  hair (cheveux et barbe), hat (chapeau), accent (ruban, boutons, au cou), outfit (veste), shirt (chemise).
 * Les couleurs de base sont gratuites ; quelques couleurs rares se débloquent.
 */
class Colors implements CosmeticSet
{
    public function items(): array
    {
        $c = fn (string $slug, string $label, string $hex, array $palettes) => Cosmetic::color($slug, $label, $hex, $palettes);

        return [
            // cheveux
            $c('corbeau', 'Noir corbeau', '#17110d', ['hair']),
            $c('brun_fonce', 'Brun foncé', '#2a1c14', ['hair']),
            $c('chatain_fonce', 'Châtain foncé', '#3b2418', ['hair']),
            $c('chatain', 'Châtain', '#7a4a24', ['hair']),
            $c('caramel', 'Caramel', '#b5782f', ['hair']),
            $c('blond', 'Blond', '#d9b56a', ['hair']),
            $c('roux', 'Roux', '#8c2f1c', ['hair']),
            $c('gris', 'Gris', '#cfcac4', ['hair']),
            $c('blanc_neige', 'Blanc', '#e6e2dc', ['hair']),
            // chapeaux, vestes, chemises, accessoires
            $c('ebene', 'Ébène', '#24211f', ['hat']),
            $c('bleu_nuit', 'Bleu nuit', '#1c2436', ['hat']),
            $c('rouge', 'Rouge', '#a3262a', ['hat', 'outfit', 'accent']),
            $c('paille', 'Paille', '#e9d6a6', ['hat']),
            $c('blanc', 'Blanc', '#fbfaf6', ['hat']),
            $c('vert_sapin', 'Vert sapin', '#1f5a46', ['hat', 'outfit']),
            $c('bordeaux', 'Bordeaux', '#5a1d24', ['hat', 'outfit']),
            $c('brun', 'Brun', '#6b4a2a', ['hat', 'outfit']),
            $c('marine', 'Marine', '#1f2c45', ['outfit']),
            $c('noir', 'Noir', '#1d1d22', ['outfit', 'shirt']),
            $c('lavande', 'Lavande', '#8b78a8', ['outfit']),
            $c('orange', 'Orange', '#d07a2a', ['outfit']),
            $c('moutarde', 'Moutarde', '#e3b23c', ['outfit']),
            $c('blanc_casse', 'Blanc cassé', '#f2eee6', ['outfit', 'shirt']),
            $c('bleu_canard', 'Bleu canard', '#3a6f8f', ['outfit', 'accent']),
            $c('olive', 'Olive', '#7d8a3c', ['outfit']),
            $c('ecru', 'Écru', '#efe6d6', ['shirt', 'accent']),
            $c('ivoire', 'Ivoire', '#f3ece0', ['shirt']),
            $c('grege', 'Grège', '#e8e2d4', ['shirt']),
            $c('sarcelle', 'Sarcelle', '#1f6f6a', ['shirt', 'accent']),
            $c('bleu_ciel', 'Bleu ciel', '#c9d8e6', ['shirt']),
            $c('rose_pale', 'Rose pâle', '#e8c8c8', ['shirt']),
            $c('coquille', "Coquille d'œuf", '#f4efe4', ['shirt']),
            $c('laiton', 'Laiton', '#c9a24a', ['accent']),
            $c('dore', 'Doré', '#d8b24c', ['accent']),
            $c('grenat', 'Grenat', '#8c1d1d', ['accent']),
            $c('vermillon', 'Vermillon', '#b3282d', ['accent']),
            $c('anthracite', 'Anthracite', '#2a2a2a', ['accent']),
            $c('nacre', 'Nacre', '#f4efe6', ['accent']),
            // couleurs rares (les succès qui les donnent se règlent dans l'administration)
            $c('or', 'Or', '#d4a72c', ['hat', 'outfit', 'accent'])->rarity('gold'),
            $c('pourpre', 'Pourpre royal', '#5b2a6e', ['hat', 'outfit'])->rarity('silver'),
            // boutique
            $c('argent', 'Argent', '#b9bec6', ['hat', 'outfit', 'accent'])->price(80),
            $c('emeraude', 'Émeraude', '#2f8a5f', ['hat', 'outfit'])->price(80),
        ];
    }
}
