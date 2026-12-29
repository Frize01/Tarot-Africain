<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un mouvement de pièces d'or d'un joueur (registre). Le solde courant est sur users.gold ;
 * `balance` garde le solde juste après ce mouvement.
 */
class GoldTransaction extends Model
{
    /** gain au temps de jeu réel, en fin de partie */
    public const PLAYTIME = 'playtime';
    /** bonus de la première partie du jour (hors plafond) */
    public const DAILY_BONUS = 'daily_bonus';
    /** crédit / retrait à la main depuis l'administration */
    public const ADMIN = 'admin';
    /** achat à la boutique (note : code de l'élément) */
    public const PURCHASE = 'purchase';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'amount', 'balance', 'reason', 'room_id', 'admin_id', 'note'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
