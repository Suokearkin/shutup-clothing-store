<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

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

    public function show(Request $request, Product $product)
    {
        // Reached through an old handle (or different capitalisation): send
        // the visitor, and search engines, to the product's current address.
        if ($request->segment(2) !== $product->handle) {
            return redirect()->route('products.show', ['product' => $product->handle] + $request->query(), 301);
        }

        $related = Product::storefront()
            ->where('id', '!=', $product->id)
            ->limit(8)
            ->get();

        return view('products.show', compact('product', 'related'));
    }
}
