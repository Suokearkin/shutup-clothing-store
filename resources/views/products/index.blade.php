@extends('layouts.app')

@section('title', 'PCMKR KH')

@section('content')
<section class="relative w-full overflow-hidden bg-black flex items-end" style="height: 100svh; min-height: 420px;">
    <div class="absolute inset-0">
        <video
            class="absolute inset-0 w-full h-full object-cover"
            autoplay muted loop playsinline
            poster="https://kh.pcmkr.art/cdn/shop/files/alive-again-hero-poster.jpg?v=1794030370&width=2000"
        >
            <source src="https://cdn.shopify.com/videos/c/o/v/49a9cf0626244369b9450d1e1495b60a.mp4" type="video/mp4">
        </video>
        <div class="absolute inset-0 bg-black/20"></div>
    </div>
    <div class="relative z-10 w-full flex justify-center" style="padding: 0 24px 80px;">
        <div class="w-full flex flex-col items-center text-center" style="max-width: 700px;">
            <p class="text-white uppercase" style="font-size: 11px; letter-spacing: 0.2em;">Alive Again</p>
            <a href="#catalog" class="mt-6 inline-block border border-white text-white uppercase hover:bg-white hover:text-[#111] transition-colors duration-300"
               style="font-size: 11px; letter-spacing: 1.98px; font-weight: 500; padding: 12px 28px;">
                Shop the collection
            </a>
        </div>
    </div>
</section>

<div id="catalog" class="max-w-[1440px] mx-auto px-1 pt-2 pb-10">
    <h1 class="text-[20px] font-normal px-3 pt-6 pb-2">Alive Again</h1>
    <div class="h-px bg-[#eee] mx-3 mb-2"></div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-1 px-1">
        @foreach ($products as $product)
            <div class="group">
                <a href="{{ route('products.show', $product) }}" class="block relative overflow-hidden bg-white" style="aspect-ratio: 1000 / 1250;">
                    @if (! empty($product->images))
                        <img src="{{ $product->images[0] }}" alt="{{ $product->title }}"
                             class="absolute inset-0 w-full h-full object-cover transition-opacity duration-300 {{ count($product->images) > 1 ? 'group-hover:opacity-0' : '' }}">
                        @if (count($product->images) > 1)
                            <img src="{{ $product->images[1] }}" alt=""
                                 class="absolute inset-0 w-full h-full object-cover opacity-0 transition-opacity duration-300 group-hover:opacity-100">
                        @endif
                    @endif
                </a>
                <div class="flex items-center justify-between pt-1 px-1">
                    <a href="{{ route('products.show', $product) }}" class="text-[11px] font-medium uppercase tracking-[0.03em] hover:opacity-60 transition-opacity">
                        {{ $product->title }}
                    </a>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-[11px] tracking-[0.03em] text-[#a4a4a4]">${{ number_format($product->price, 2) }}</span>
                        <a href="{{ route('products.show', $product) }}" aria-label="View {{ $product->title }}" class="w-6 h-6 flex items-center justify-center hover:opacity-60 transition-opacity">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" class="w-3 h-3">
                                <line x1="12" y1="3" x2="12" y2="21"/>
                                <line x1="3" y1="12" x2="21" y2="12"/>
                            </svg>
                        </a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>

@php $feedImages = collect($products)->pluck('images')->flatten()->filter()->take(8); @endphp
@if ($feedImages->isNotEmpty())
<section class="stf border-t border-[#eee] py-8">
    <div class="flex overflow-x-auto gap-1 px-1 snap-x snap-mandatory" style="scrollbar-width: none;">
        @foreach ($feedImages as $img)
            <a href="{{ route('home') }}#catalog" class="shrink-0 snap-start relative overflow-hidden bg-white" style="width: 62vw; max-width: 340px; aspect-ratio: 900/1200;">
                <img src="{{ $img }}" alt="" class="absolute inset-0 w-full h-full object-cover">
            </a>
        @endforeach
    </div>
</section>
@endif

<a href="#catalog" id="shop-alive-again" class="hidden fixed z-30 border border-white text-white uppercase hover:bg-white hover:text-[#111] transition-colors duration-300"
   style="top: 50%; left: 50%; transform: translate(-50%, -50%); font-size: 11px; letter-spacing: 1.98px; font-weight: 500; padding: 12px 28px;">
    Shop Alive Again
</a>
<script>
    (function () {
        var btn = document.getElementById('shop-alive-again');
        var hero = document.querySelector('section.relative.bg-black');
        if (!btn || !hero) return;
        function onScroll() {
            var r = hero.getBoundingClientRect();
            var inView = r.top < window.innerHeight * 0.6 && r.bottom > window.innerHeight * 0.2;
            btn.classList.toggle('hidden', !inView);
        }
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    })();
</script>
@endsection
