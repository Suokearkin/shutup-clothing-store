@extends('layouts.app')

@section('title', $product->title . ' — PCMKR KH')

@section('content')
<div class="max-w-[1200px] mx-auto px-5 pt-16 pb-20 grid md:grid-cols-2 gap-12">
    <div class="grid grid-cols-2 gap-2">
        @foreach ($product->images as $img)
            <div class="aspect-[4/5] bg-[#f4f4f4] overflow-hidden">
                <img src="{{ $img }}" alt="{{ $product->title }}" class="w-full h-full object-cover">
            </div>
        @endforeach
    </div>

    <div>
        <h1 class="text-[24px] font-medium tracking-[-0.01em] mb-2">{{ $product->title }}</h1>
        <p class="text-[16px] text-[#8c8c8c] mb-6">${{ number_format($product->price, 2) }}</p>

        <form method="POST" action="{{ route('cart.add', $product) }}" class="mb-8 space-y-4">
            @csrf

            @if (! empty($product->sizes))
                <div>
                    <p class="text-[11px] uppercase tracking-[0.14em] mb-2">Size</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($product->sizes as $size)
                            <label class="cursor-pointer">
                                <input type="radio" name="size" value="{{ $size }}" class="peer sr-only" @checked($loop->first) required>
                                <span class="inline-block px-4 py-2 border border-[#e5e5e5] text-[12px] peer-checked:bg-[#111] peer-checked:text-white transition-colors">
                                    {{ $size }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            <button type="submit"
                @if (! $product->available) disabled @endif
                class="w-full md:w-auto px-10 py-3 text-[11px] uppercase tracking-[0.14em] border border-[#111] hover:bg-[#111] hover:text-white transition-colors disabled:opacity-40">
                @if ($product->available) Add to cart @else Sold out @endif
            </button>
        </form>

        <div class="text-[12px] leading-[1.8] text-[#333]">
            {{ $product->description }}
        </div>
    </div>
</div>

@if ($related->isNotEmpty())
<section class="border-t border-[#eee] pt-8 pb-16 overflow-hidden">
    <h2 class="text-[11px] uppercase tracking-[0.14em] px-5 mb-4">Best Sellers</h2>
    <div class="psc__track flex gap-3 px-5" id="psc-track">
        @foreach ($related->concat($related) as $item)
            <a href="{{ route('products.show', $item) }}" class="shrink-0 group" style="width: 180px;">
                <div class="relative overflow-hidden bg-[#f4f4f4]" style="aspect-ratio: 4/5;">
                    @if (! empty($item->images))
                        <img src="{{ $item->images[0] }}" alt="{{ $item->title }}"
                             class="absolute inset-0 w-full h-full object-cover transition-transform duration-500 group-hover:scale-105">
                    @endif
                </div>
                <p class="mt-2 text-[11px] uppercase tracking-[0.03em]">{{ $item->title }}</p>
                <p class="text-[11px] text-[#a4a4a4]">${{ number_format($item->price, 2) }}</p>
            </a>
        @endforeach
    </div>
</section>
<style>
    .psc__track { width: max-content; animation: psc-scroll 26s linear infinite; }
    .psc__track:hover { animation-play-state: paused; }
</style>
<script>
    (function () {
        var track = document.getElementById('psc-track');
        if (!track) return;
        var half = track.scrollWidth / 2;
        var styleEl = document.createElement('style');
        styleEl.textContent = '@keyframes psc-scroll { from { transform: translateX(0); } to { transform: translateX(-' + half + 'px); } }';
        document.head.appendChild(styleEl);
    })();
</script>
@endif
@endsection
