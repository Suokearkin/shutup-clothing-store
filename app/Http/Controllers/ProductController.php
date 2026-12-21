<?php

namespace App\Http\Controllers;

use App\Models\Product;

class ProductController extends Controller
{
    public function index()
    {
        $products = Product::where('available', true)->orderBy('sort_order')->get();

        return view('products.index', compact('products'));
    }

    public function shop()
    {
        $products = Product::where('available', true)->orderBy('sort_order')->get();

        return view('products.shop', compact('products'));
    }

    public function show(Product $product)
    {
        $related = Product::where('available', true)
            ->where('id', '!=', $product->id)
            ->orderBy('sort_order')
            ->limit(8)
            ->get();

        return view('products.show', compact('product', 'related'));
    }
}
