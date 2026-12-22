<?php

namespace App\Http\Controllers;

use App\Models\Product;

class ProductController extends Controller
{
    public function index()
    {
        $products = Product::storefront()->get();

        return view('products.index', compact('products'));
    }

    public function shop()
    {
        $products = Product::storefront()->get();

        return view('products.shop', compact('products'));
    }

    public function show(Product $product)
    {
        $related = Product::storefront()
            ->where('id', '!=', $product->id)
            ->limit(8)
            ->get();

        return view('products.show', compact('product', 'related'));
    }
}
