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
            'is_admin' => 'boolean',
            // apparence du personnage 3D (App\Cosmetics\AvatarLook), null = jamais personnalisée
            'look' => 'array',
        ];
    }

    /** Succès obtenus (date et partie d'obtention dans le pivot). */
    public function achievements(): BelongsToMany
    {
        return $this->belongsToMany(Achievement::class, 'user_achievements')->withPivot('room_id', 'earned_at');
    }

    /** Titres obtenus (date et partie d'obtention dans le pivot). */
    public function titles(): BelongsToMany
    {
        return $this->belongsToMany(Title::class, 'user_titles')->withPivot('room_id', 'earned_at');
    }

    /** Titre choisi par le joueur (affiché à côté de son pseudo). */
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

    public function logs(): HasMany
    {
        return $this->hasMany(GameLog::class);
    }
}
