<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'identifier'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'pivot'
    ];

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
        ];
    }

    /**
     * The user's bluetooth devices.
     *
     */
    public function bluetoothDevices(): HasMany {
        return $this->hasMany(BluetoothDevice::class);
    }

    /**
     * The user's events.
     *
     */
    public function events(): HasMany {
        return $this->hasMany(Event::class);
    }

    /**
     * Catalogs that the user is signed up on.
     *
     */
    public function catalogs(): BelongsToMany {
        return $this->belongsToMany(Catalog::class)->withTimestamps();
    }

    /**
     * Events that the user has to participate.
     *
     */
    public function mandatoryEvents(): BelongsToMany {
        return $this->belongsToMany(Event::class,"event_user");
    }

}
