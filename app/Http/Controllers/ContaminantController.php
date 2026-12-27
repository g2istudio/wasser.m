<?php

namespace App\Http\Controllers;

use App\Support\Contaminants;

/** Reference of water contaminants: /schadstoffe and /schadstoffe/{key}. */
class ContaminantController extends Controller
{
    public function index()
    {
        return view('contaminants.index');
    }

    public function show(string $key)
    {
        if (! $item = Contaminants::find($key)) {
            return PageController::notFound();
        }
        $found = Contaminants::devices($key);

        return view('contaminants.show', ['key' => $key, 'item' => $item, 'text' => Contaminants::text($key), 'limits' => Contaminants::limits($key),
            'found' => $found, 'products' => Contaminants::products($found['devices'])]);
    }
}
