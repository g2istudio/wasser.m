<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaterRegion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['hardness_min_dh' => 'float', 'hardness_max_dh' => 'float', 'nitrate_mg_l' => 'float',
            'chloride_mg_l' => 'float', 'sodium_mg_l' => 'float', 'measured_on' => 'date', 'verified' => 'boolean'];
    }

    /** Most specific published entry for a 5-digit postcode. */
    public static function forPlz(string $plz): ?self
    {
        $plz = preg_replace('/\D/', '', $plz);
        if (strlen($plz) !== 5) {
            return null;
        }
        $prefixes = array_map(fn ($n) => substr($plz, 0, $n), range(1, 5));

        return self::where('verified', true)->whereIn('plz_prefix', $prefixes)
            ->get()->sortByDesc(fn ($r) => strlen($r->plz_prefix))->first();
    }
}
