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
}
