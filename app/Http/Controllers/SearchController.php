<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function suggest(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        if ($q === '') {
            return response()->json(['products' => []]);
        }

        $products = Product::where('available', true)
            ->where(function ($query) use ($q) {
                $query->where('title', 'like', "%{$q}%")
                    ->orWhere('collection', 'like', "%{$q}%");
            })
            ->orderBy('sort_order')
            ->limit(8)
            ->get(['title', 'handle', 'price', 'images']);

        return response()->json([
            'products' => $products->map(fn ($p) => [
                'title' => $p->title,
                'url' => route('products.show', $p),
                'price' => number_format($p->price, 2),
                'image' => $p->resolved_images[0] ?? null,
            ]),
        ]);
    }
}
