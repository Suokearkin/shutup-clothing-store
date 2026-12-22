@extends('admin.layout')

@section('title', 'Products — SHUT.UP Admin')

@section('content')
<div class="flex items-center justify-between mb-6">
    <h1 class="text-[20px] font-normal">Products</h1>
    <a href="{{ route('admin.products.create') }}" class="inline-block border border-[#111] text-[11px] uppercase tracking-[0.1em] px-4 py-2 hover:bg-[#111] hover:text-white transition-colors">
        Add product
    </a>
</div>

<table class="w-full text-[13px]">
    <thead>
        <tr class="text-left text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] border-b border-[#eee]">
            <th class="py-2 pr-4">Title</th>
            <th class="py-2 pr-4">Price</th>
            <th class="py-2 pr-4">Collection</th>
            <th class="py-2 pr-4">Stock</th>
            <th class="py-2 pr-4">Available</th>
            <th class="py-2 pr-4"></th>
        </tr>
    </thead>
    <tbody>
        @foreach ($products as $product)
            <tr class="border-b border-[#eee]">
                <td class="py-3 pr-4">{{ $product->title }}</td>
                <td class="py-3 pr-4">${{ number_format($product->price, 2) }}</td>
                <td class="py-3 pr-4">{{ $product->collection ?? '—' }}</td>
                <td class="py-3 pr-4">{{ $product->stock }}</td>
                <td class="py-3 pr-4">{{ $product->available ? 'Yes' : 'No' }}</td>
                <td class="py-3 pr-4 text-right whitespace-nowrap">
                    <a href="{{ route('admin.products.edit', $product) }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60 mr-4">Edit</a>
                    <form method="POST" action="{{ route('admin.products.destroy', $product) }}" class="inline" onsubmit="return confirm('Delete {{ addslashes($product->title) }}? This cannot be undone.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-[11px] uppercase tracking-[0.1em] text-red-600 hover:opacity-60">Delete</button>
                    </form>
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="mt-6">
    {{ $products->links() }}
</div>
@endsection
