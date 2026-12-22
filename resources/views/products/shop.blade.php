@extends('layouts.app')

@section('title', 'Shop — SHUT.UP')

@section('content')
<div id="catalog" class="max-w-[1440px] mx-auto px-1 pt-16 pb-10" style="scroll-margin-top: 64px;">
    <h1 class="text-[20px] font-normal px-3 pt-6 pb-2">Say Less.</h1>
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
