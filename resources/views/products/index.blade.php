@extends('layouts.app')

@section('title', 'Shop — PCMKR KH')

@section('content')
<div class="max-w-[1200px] mx-auto px-5 pt-16 pb-20">
    <h1 class="text-[28px] font-medium tracking-[-0.01em] mb-10">Catalog</h1>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
        @foreach ($products as $product)
            <a href="{{ route('products.show', $product) }}" class="block group">
                <div class="aspect-[4/5] bg-[#f4f4f4] overflow-hidden mb-3">
                    @if (! empty($product->images))
                        <img src="{{ $product->images[0] }}" alt="{{ $product->title }}"
                             class="w-full h-full object-cover group-hover:opacity-80 transition-opacity">
                    @endif
                </div>
                <p class="text-[12px] uppercase tracking-[0.08em]">{{ $product->title }}</p>
                <p class="text-[12px] text-[#8c8c8c]">${{ number_format($product->price, 2) }}</p>
            </a>
        @endforeach
    </div>
</div>
@endsection
