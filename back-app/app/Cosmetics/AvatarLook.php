<?php

namespace App\Cosmetics;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Apparence du personnage 3D (miroir de la crypte), stockée en JSON dans users.look.
 * Même forme que le type AvatarLook du front (front-app/src/core/three/characters.ts).
 * Chaque champ correspond à une catégorie du catalogue, ou à une palette de couleurs.
 */
class AvatarLook
{
    /** champ du look => catégorie du catalogue */
    public const ITEMS = [
        'skin' => 'skin', 'mood' => 'mood', 'hair' => 'hair', 'hat' => 'hat', 'beard' => 'beard',
        'mustache' => 'mustache', 'glasses' => 'glasses', 'neck' => 'neck', 'build' => 'build',
    ];

    /** champ de couleur du look => palette (null autorisé pour les boutons : « sans boutons ») */
    public const COLORS = [
        'hairColor' => 'hair', 'hatColor' => 'hat', 'hatBand' => 'accent', 'coat' => 'outfit',
        'shirt' => 'shirt', 'buttons' => 'accent', 'neckColor' => 'accent',
    ];

    public function __construct(private readonly CosmeticCatalog $catalog, private readonly PlayerCosmetics $player) {}

    /**
     * Vérifie un look envoyé par le joueur : chaque valeur doit exister dans le catalogue et
     * lui appartenir. Renvoie le look nettoyé (champs connus seulement, couleurs en minuscules).
     *
     * @throws ValidationException
     */
    public function validateFor(User $user, mixed $look): array
    {
        if (!is_array($look)) {
            throw ValidationException::withMessages(['look' => 'Apparence invalide.']);
        }
        $owned  = $this->player->owned($user);
        $clean  = [];
        $errors = [];
        $check  = function (string $field, ?Cosmetic $item) use (&$clean, &$errors, $owned) {
            if (!$item) {
                $errors["look.{$field}"] = 'Valeur inconnue.';
            } elseif (!isset($owned[$item->code])) {
                $errors["look.{$field}"] = "« {$item->getLabel()} » n'est pas encore débloqué.";
            } else {
                $clean[$field] = $item->getValue();
            }
        };

        foreach (self::ITEMS as $field => $category) {
            $check($field, array_key_exists($field, $look) ? $this->catalog->find($category, $look[$field]) : null);
        }
        foreach (self::COLORS as $field => $palette) {
            if ($field === 'buttons' && array_key_exists($field, $look) && $look[$field] === null) {
                $clean[$field] = null;
                continue;
            }
            $check($field, array_key_exists($field, $look) ? $this->catalog->findColor($palette, $look[$field]) : null);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }
}
