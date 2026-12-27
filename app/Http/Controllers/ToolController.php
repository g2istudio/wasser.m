<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

class ToolController extends Controller
{
    public function costCalculator(Request $request)
    {
        $product = $request->filled('product')
            ? Product::published()->with('replacementFilters')->where('slug', $request->query('product'))->first()
            : null;

        return view('tools.cost-calculator', compact('product'));
    }

    public function finder()
    {
        return view('tools.finder');
    }

    public function search(Request $request, \App\Services\CatalogSearch $search)
    {
        $q = is_string($request->query('q')) ? $request->query('q') : '';

        return view('tools.search', ['data' => $search->search($request->only(['q', 'cat', 'brand', 'f', 'price_max', 'sort'])),
            'filters' => \App\Support\FilterCatalog::search($q)['items'],
            'contaminants' => \App\Support\Contaminants::search($q)]);
    }
}
