<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Finder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinderController extends Controller
{
    public function __invoke(Request $request, Finder $finder): JsonResponse
    {
        $answers = $request->validate([
            'use' => ['nullable', 'in:drinking,house,hydrogen,office'],
            'install' => ['nullable', 'in:no_install,under_sink,any'],
            'household' => ['nullable', 'in:1,3,5'],
            'budget' => ['nullable', 'in:600,1500,3000,any'],
            'concerns' => ['nullable', 'array'],
            'concerns.*' => ['string', 'max:20'],
            'extras' => ['nullable', 'array'],
            'extras.*' => ['string', 'max:20'],
        ]);

        return response()->json($finder->recommend($answers));
    }
}
