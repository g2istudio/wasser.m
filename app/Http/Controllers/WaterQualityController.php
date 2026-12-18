<?php

namespace App\Http\Controllers;

use App\Models\WaterRegion;
use App\Support\WaterAdvice;
use Illuminate\Http\Request;

class WaterQualityController extends Controller
{
    public function show(Request $request)
    {
        $plz = preg_replace('/\D/', '', (string) $request->query('plz'));
        $region = $plz ? WaterRegion::forPlz($plz) : null;
        $manual = is_numeric($request->query('dh')) ? max(0, min(60, (float) $request->query('dh'))) : null;
        $dh = $manual ?? ($region && $region->hardness_max_dh !== null
            ? (($region->hardness_min_dh ?? $region->hardness_max_dh) + $region->hardness_max_dh) / 2 : null);

        return view('tools.water', [
            'plz' => $plz, 'region' => $region, 'dh' => $dh, 'manual' => $manual !== null,
            'range' => $dh !== null ? WaterAdvice::range($dh) : null,
            'recommendations' => $dh !== null ? WaterAdvice::recommendations($dh, $region?->nitrate_mg_l) : [],
        ]);
    }
}
