@extends('layouts.app')

@section('title', 'SHUT.UP')

@section('content')
<section id="alive-again-hero" class="relative w-full overflow-hidden bg-black flex flex-col items-center justify-center text-center" style="height: 100svh; min-height: 420px; padding: 24px;">
    <h1 class="text-white uppercase" style="font-size: clamp(28px, 9vw, 44px); font-weight: 500; letter-spacing: 0.02em; line-height: 1.1;">Say Less.</h1>
    <a href="{{ route('shop') }}" class="inline-block border border-white text-white uppercase hover:bg-white hover:text-[#111] transition-colors duration-300 mt-10"
       style="font-size: 11px; letter-spacing: 1.98px; font-weight: 500; padding: 12px 28px;">
        Shop the collection
    </a>
</section>

<div id="catalog" class="max-w-[1440px] mx-auto px-1 pt-2 pb-10" style="scroll-margin-top: 64px;">
    <h2 class="text-[20px] font-normal px-3 pt-6 pb-2">Shop All</h2>
    <div class="h-px bg-[#eee] mx-3 mb-2"></div>

    @include('products._grid', ['products' => $products])
</div>

@php $feedImages = collect($products)->pluck('resolved_images')->flatten()->filter()->take(8); @endphp
@if ($feedImages->isNotEmpty())
<section class="stf border-t border-[#eee] py-8 overflow-hidden">
    <div class="stf__track flex gap-1 px-1" id="stf-track">
        @foreach ($feedImages->concat($feedImages) as $img)
            <a href="{{ route('shop') }}" class="stf__card shrink-0 relative overflow-hidden bg-white" style="width: 62vw; max-width: 340px; aspect-ratio: 900/1200;">
                <img src="{{ $img }}" alt="" class="absolute inset-0 w-full h-full object-cover">
            </a>
        @endforeach
    </div>
</section>
<style>
    .stf__track { width: max-content; animation: stf-scroll 32s linear infinite; }
    .stf:hover .stf__track { animation-play-state: paused; }
</style>
<script>
    (function () {
        var track = document.getElementById('stf-track');
        if (!track) return;
        var half = track.scrollWidth / 2;
        var styleEl = document.createElement('style');
        styleEl.textContent = '@keyframes stf-scroll { from { transform: translateX(0); } to { transform: translateX(-' + half + 'px); } }';
        document.head.appendChild(styleEl);
    })();
</script>
@endif
@endsection
