<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un élément de personnalisation acheté par un joueur à la boutique (App\Shop\Shop). */
class CosmeticPurchase extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'cosmetic_id', 'price', 'gold_transaction_id'];

    protected function casts(): array
    {
        return ['price' => 'integer', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cosmetic(): BelongsTo
    {
        return $this->belongsTo(Cosmetic::class);
    }
}
