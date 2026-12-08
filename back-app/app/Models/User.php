<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['firstname', 'lastname', 'email', 'password', 'is_guest'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /** valeurs par défaut aussi sur un modèle tout juste créé (inscription, invité : renvoyé tel quel au front) */
    protected $attributes = ['gold' => 0];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_guest' => 'boolean',
            // IA ajoutée dans un lobby (cf. App\Game\Support\Bots)
            'is_bot' => 'boolean',
            'is_admin' => 'boolean',
            // apparence du personnage 3D (App\Cosmetics\AvatarLook), null = jamais personnalisée
            'look' => 'array',
            // pièces d'or (solde ; chaque mouvement est dans gold_transactions)
            'gold' => 'integer',
        ];
    }

    /** Succès obtenus (date et partie d'obtention dans le pivot). */
    public function achievements(): BelongsToMany
    {
        return $this->belongsToMany(Achievement::class, 'user_achievements')->withPivot('room_id', 'earned_at');
    }

    /** Titre choisi par le joueur parmi ceux que ses succès lui donnent (affiché à côté de son pseudo). */
    public function activeTitle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Title::class, 'active_title_id');
    }

    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'room_player')
                    ->withPivot('position', 'is_ready', 'is_host')
                    ->using(RoomPlayer::class);
    }

    /** Mouvements de pièces d'or (registre ; le solde est dans users.gold). */
    public function goldTransactions(): HasMany
    {
        return $this->hasMany(GoldTransaction::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(GameLog::class);
    }
}
