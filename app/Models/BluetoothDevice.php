<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BluetoothDevice extends Model
{
    /** @use HasFactory<\Database\Factories\BluetoothDeviceFactory> */
    use HasFactory;
    protected $fillable = [
        'deviceName',
        'uuid',
        'code',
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
     * The user that uploaded this device in the system.
     */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    /**
     * All the catalogs that use this device.
     *
     */
    public function catalogs(): HasMany {
        return $this->hasMany(Catalog::class);
    }

    /**
     * Determines wether this device is in use.
     * @return bool
     */
    public function canBeUsed(){
        $canBeUsed=true;

        foreach ($this->catalogs as $catalog) {
            if ($catalog->isActive()) {
                $canBeUsed=false;
                break;
            }
        }

        return $canBeUsed;
    }
}
