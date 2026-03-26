<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Catalog extends Model
{
    /** @use HasFactory<\Database\Factories\CatalogFactory> */
    use HasFactory;
    protected $fillable = [
        'name',
        'lengthInMin',
        'type',
        'isGPSNeeded',
        'signUpCode',
        'bluetooth_device_id',
        'latitude',
        'longitude',
        'qrFileName',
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
     * All users that signed up on this catalog.
     */
    public function users(): BelongsToMany {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * All users that signed up on this catalog.
     */
    public function event(): BelongsTo {
        return $this->belongsTo(Event::class);
    }

    /**
     * All users that signed up on this catalog.
     */
    public function bluetoothDevice(): BelongsTo {
        return $this->belongsTo(BluetoothDevice::class);
    }

    public function isActive(){
        return now() <= Carbon::parse($this->created_at)->addMinutes($this->lengthInMin);
    }

    public static function generateSignUpCode($type)
        {
            $code = "";
            $isAvailable = true;

            do {
                $code = fake()->regexify($type === 'code' ? '[A-Z0-9]{6}' : '[A-Z0-9]{20}');

                $catalogs = Catalog::where('signUpCode', $code)->get();

                $isAvailable = true;

                if ($catalogs) {
                    foreach ($catalogs as $catalog) {
                        if ($catalog->isActive()) {
                            $isAvailable = false;
                            break;
                        }
                    }
                }
            } while (!$isAvailable);

            return $code;
        }

// Source - https://stackoverflow.com/a/14751773
// Posted by martinstoeckli, modified by community. See post 'Timeline' for change history
// Retrieved 2026-03-09, License - CC BY-SA 4.0

    /**
     * Calculates the great-circle distance between two points, with
     * the Haversine formula.
     * @param float $latitudeFrom Latitude of start point in [deg decimal]
     * @param float $longitudeFrom Longitude of start point in [deg decimal]
     * @param float $latitudeTo Latitude of target point in [deg decimal]
     * @param float $longitudeTo Longitude of target point in [deg decimal]
     * @param float $earthRadius Mean earth radius in [m]
     * @return float Distance between points in [m] (same as earthRadius)
     */
    public static function haversineGreatCircleDistance(
        $latitudeFrom,
        $longitudeFrom,
        $latitudeTo,
        $longitudeTo,
        $earthRadius = 6371000
    ) {
        // convert from degrees to radians
        $latFrom = deg2rad($latitudeFrom);
        $lonFrom = deg2rad($longitudeFrom);
        $latTo = deg2rad($latitudeTo);
        $lonTo = deg2rad($longitudeTo);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)));
        return $angle * $earthRadius;
    }

        /**
         * Determines if a code is available for use, if not, provides the catalog that its assigned to.
         * @param mixed $code The code that we want to check.
         * @return array{activeCatalog: null, isAvailable: bool|array{activeCatalog: \stdClass|null, isAvailable: bool}}
         */
        public static function isCodeAvailable($code)
        {
            $catalogs = Catalog::where('signUpCode', $code)->get();

            $isAvailable = true;
            $activeCatalog = null;

            if ($catalogs) {
                foreach ($catalogs as $catalog) {
                    if ($catalog->isActive()) {
                        $isAvailable = false;
                        $activeCatalog = $catalog;
                        break;
                    }
                }
            }

            return ["isAvailable" => $isAvailable, "activeCatalog" => $activeCatalog];
        }

}
