<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    /** @use HasFactory<\Database\Factories\EventFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [

    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [

        ];
    }

    /**
     * The user that created this event.
     */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    /**
     * All catalogs for this event.
     */
    public function catalogs(): HasMany {
        return $this->hasMany(Catalog::class);
    }

    /**
     * Users that has to participate.
     *
     */
    public function mandatoryToUsers(): BelongsToMany {
        return $this->belongsToMany(User::class,"event_user");
    }
}
