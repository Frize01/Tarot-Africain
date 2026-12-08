<?php

namespace App\Cosmetics;

/**
 * Apparence du personnage 3D (miroir de la crypte), stockée en JSON dans users.look.
 * Miroir du type AvatarLook du front (front-app/src/core/three/characters.ts) : mêmes champs,
 * mêmes valeurs possibles. Les couleurs sont libres (#rrggbb) ; le front les ramène à ses palettes.
 * À tenir à jour quand une option est ajoutée côté front.
 */
class AvatarLook
{
    public const SKINS = ['clair', 'mat', 'fonce'];
    public const HAIRS = ['court', 'plaque', 'chignon', 'macarons', 'afro', 'long', 'chauve'];
    public const HATS = ['aucun', 'feutre', 'casquette', 'beret', 'kufi', 'toque'];
    public const BEARDS = ['aucune', 'courte', 'pleine', 'bouc'];
    public const GLASSES = ['aucunes', 'rondes', 'monocle'];
    public const NECKS = ['rien', 'cravate', 'noeud', 'foulard', 'collier'];
    public const MOODS = ['neutral', 'smile', 'grumpy'];
    public const BUILDS = [0.92, 1, 1.12];

    private const COLOR = 'regex:/^#[0-9a-fA-F]{6}$/';

    /** Règles de validation (préfixées par $prefix, ex. 'look.'). */
    public static function rules(string $prefix = ''): array
    {
        $in = fn (array $values) => 'in:' . implode(',', $values);

        return [
            $prefix . 'skin'      => ['required', $in(self::SKINS)],
            $prefix . 'hair'      => ['required', $in(self::HAIRS)],
            $prefix . 'hairColor' => ['required', self::COLOR],
            $prefix . 'hat'       => ['required', $in(self::HATS)],
            $prefix . 'hatColor'  => ['required', self::COLOR],
            $prefix . 'hatBand'   => ['required', self::COLOR],
            $prefix . 'beard'     => ['required', $in(self::BEARDS)],
            $prefix . 'mustache'  => ['required', 'boolean'],
            $prefix . 'glasses'   => ['required', $in(self::GLASSES)],
            $prefix . 'coat'      => ['required', self::COLOR],
            $prefix . 'shirt'     => ['required', self::COLOR],
            $prefix . 'buttons'   => ['present', 'nullable', self::COLOR],
            $prefix . 'neck'      => ['required', $in(self::NECKS)],
            $prefix . 'neckColor' => ['required', self::COLOR],
            $prefix . 'build'     => ['required', 'numeric', $in(self::BUILDS)],
            $prefix . 'mood'      => ['required', $in(self::MOODS)],
        ];
    }

    /** Ne garde que les champs connus, typés comme le front les attend. */
    public static function normalize(array $look): array
    {
        return [
            'skin'      => $look['skin'],
            'hair'      => $look['hair'],
            'hairColor' => strtolower($look['hairColor']),
            'hat'       => $look['hat'],
            'hatColor'  => strtolower($look['hatColor']),
            'hatBand'   => strtolower($look['hatBand']),
            'beard'     => $look['beard'],
            'mustache'  => (bool) $look['mustache'],
            'glasses'   => $look['glasses'],
            'coat'      => strtolower($look['coat']),
            'shirt'     => strtolower($look['shirt']),
            'buttons'   => $look['buttons'] === null ? null : strtolower($look['buttons']),
            'neck'      => $look['neck'],
            'neckColor' => strtolower($look['neckColor']),
            'build'     => (float) $look['build'],
            'mood'      => $look['mood'],
        ];
    }
}
