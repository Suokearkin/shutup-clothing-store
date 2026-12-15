@extends('layouts.app')

@section('title', $product->title . ' — PCMKR KH')

@section('content')
<form method="POST" action="{{ route('cart.add', $product) }}" id="pdp-form">
@csrf

<div class="pt-16 pb-28">
    <div class="max-w-[900px] mx-auto overflow-hidden" id="pdp-gallery">
        <div class="flex transition-transform duration-400 ease-out" id="pdp-gallery-track">
            @foreach ($product->images as $img)
                <div class="w-full shrink-0 bg-[#f4f4f4]">
                    <img src="{{ $img }}" alt="{{ $product->title }} {{ $loop->iteration }}" class="w-full h-auto object-cover">
                </div>
            @endforeach
        </div>
    </div>

    <div class="max-w-[420px] mx-auto px-5 pt-6 text-center">
        <h1 class="text-[13px] uppercase tracking-[0.1em] font-medium mb-3">{{ $product->title }}</h1>

        <p class="text-[12px] leading-[1.7] text-[#666]">
            <span id="pdp-short">{{ \Illuminate\Support\Str::limit($product->description, 90) }}</span>
            @if (strlen($product->description) > 90)
                <button type="button" id="pdp-more-toggle" class="underline font-medium">Details +</button>
                <span id="pdp-full" class="hidden">{{ $product->description }}</span>
            @endif
        </p>

        <p class="text-[13px] mt-4 mb-5">${{ number_format($product->price, 2) }}</p>

        <ul class="text-left">
            <li class="flex items-center justify-center gap-2 py-3 border-t border-[#ececec] text-[10px] uppercase tracking-[0.1em] text-[#666]">
                <svg viewBox="0 0 24 24" fill="none" class="w-4 h-4 shrink-0"><path d="M2.8 7h9.4v8.4H2.8z" stroke="currentColor" stroke-width="1.2"/><path d="M12.2 9.8h3.6l2.8 2.8v2.8h-6.4z" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/><circle cx="6.6" cy="17.3" r="1.7" stroke="currentColor" stroke-width="1.2"/><circle cx="15.8" cy="17.3" r="1.7" stroke="currentColor" stroke-width="1.2"/></svg>
                Shipped within 3-5 business days
            </li>
            <li class="flex items-center justify-center gap-2 py-3 border-t border-b border-[#ececec] text-[10px] uppercase tracking-[0.1em] text-[#666]">
                <svg viewBox="0 0 24 24" fill="none" class="w-4 h-4 shrink-0"><path d="M4 9.5h16v9.5H4z" stroke="currentColor" stroke-width="1.2"/><path d="M3 5.5h18v4H3z" stroke="currentColor" stroke-width="1.2"/><path d="M12 9.5v9.5" stroke="currentColor" stroke-width="1.2"/></svg>
                Easy returns within 14 days
            </li>
        </ul>
    </div>
</div>

<div class="fixed bottom-0 inset-x-0 z-30 bg-white border-t border-[#eee] py-3 px-4">
    <div class="max-w-[420px] mx-auto flex items-center gap-3">
        <button type="button" class="shrink-0 w-11 h-11 rounded-full border border-[#e5e5e5] flex items-center justify-center" aria-label="Size guide">
            <svg viewBox="0 0 24 24" fill="none" class="w-4 h-4"><path d="M3 7l14 14 4-4L7 3 3 7z" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/><path d="M7.5 7.5l2 2M11 11l2 2M14.5 14.5l2 2" stroke="currentColor" stroke-width="1.2"/></svg>
        </button>

        @if (! empty($product->sizes))
            <div class="flex items-center justify-center gap-2">
                @foreach ($product->sizes as $size)
                    <label class="cursor-pointer shrink-0">
                        <input type="radio" name="size" value="{{ $size }}" class="peer sr-only" @checked($loop->first) required>
                        <span class="w-9 h-9 flex items-center justify-center rounded-full border border-[#e5e5e5] text-[11px] text-blue-600 peer-checked:bg-[#111] peer-checked:text-white peer-checked:border-[#111] transition-colors">
                            {{ $size }}
                        </span>
                    </label>
                @endforeach
            </div>
        @endif

        <button type="submit"
            @if (! $product->available) disabled @endif
            class="flex-1 min-w-0 rounded-full px-6 py-3 text-[11px] uppercase tracking-[0.1em] border border-[#111] bg-white hover:bg-[#111] hover:text-white transition-colors disabled:opacity-40 whitespace-nowrap">
            @if ($product->available) Add to cart &middot; ${{ number_format($product->price, 2) }} @else Sold out @endif
        </button>
    </div>

    @if (count($product->images) > 1)
        <div class="max-w-[420px] mx-auto flex items-center gap-2 mt-2" style="padding-left: 56px;">
            <button type="button" id="pdp-prev" class="shrink-0 text-[#999] hover:text-[#111]" aria-label="Previous image">&#9664;</button>
            <div class="flex-1 h-1 rounded-full bg-[#eee] overflow-hidden">
                <div id="pdp-progress" class="h-full bg-[#999] transition-all duration-300" style="width: {{ 100 / count($product->images) }}%;"></div>
            </div>
            <button type="button" id="pdp-next" class="shrink-0 text-[#999] hover:text-[#111]" aria-label="Next image">&#9654;</button>
        </div>
    @endif
</div>

</form>

@if ($related->isNotEmpty())
<section class="border-t border-[#eee] pt-8 pb-28 overflow-hidden">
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

<script>
    (function () {
        var gallery = document.getElementById('pdp-gallery');
        var track = document.getElementById('pdp-gallery-track');
        var prev = document.getElementById('pdp-prev');
        var next = document.getElementById('pdp-next');
        var progress = document.getElementById('pdp-progress');
        if (!track || !prev || !next) return;
        var total = track.children.length;
        var index = 0;
        var dragStartX = null;
        var dragDeltaX = 0;
        var dragging = false;

        function setTransform(offsetPercent, animate) {
            track.style.transition = animate ? 'transform .4s ease-out' : 'none';
            track.style.transform = 'translateX(calc(-' + (index * 100) + '% + ' + offsetPercent + 'px))';
        }
        function render(animate) {
            setTransform(0, animate !== false);
            if (progress) {
                progress.style.width = (100 / total) + '%';
                progress.style.marginLeft = (index * (100 / total)) + '%';
            }
            prev.style.visibility = index === 0 ? 'hidden' : 'visible';
            next.style.visibility = index === total - 1 ? 'hidden' : 'visible';
        }
        function goTo(i) {
            index = Math.max(0, Math.min(total - 1, i));
            render();
        }

        prev.addEventListener('click', function () { goTo(index - 1); });
        next.addEventListener('click', function () { goTo(index + 1); });

        if (gallery && total > 1) {
            gallery.addEventListener('pointerdown', function (e) {
                dragging = true;
                dragStartX = e.clientX;
                track.style.transition = 'none';
                gallery.setPointerCapture(e.pointerId);
            });
            gallery.addEventListener('pointermove', function (e) {
                if (!dragging) return;
                dragDeltaX = e.clientX - dragStartX;
                setTransform(dragDeltaX, false);
            });
            function endDrag() {
                if (!dragging) return;
                dragging = false;
                var threshold = gallery.offsetWidth * 0.15;
                if (dragDeltaX > threshold) {
                    goTo(index - 1);
                } else if (dragDeltaX < -threshold) {
                    goTo(index + 1);
                } else {
                    render();
                }
                dragDeltaX = 0;
            }
            gallery.addEventListener('pointerup', endDrag);
            gallery.addEventListener('pointercancel', endDrag);
            gallery.addEventListener('pointerleave', function () { if (dragging) endDrag(); });
        }

        render(false);
    })();
</script>

<script>
    (function () {
        var toggle = document.getElementById('pdp-more-toggle');
        if (!toggle) return;
        var short = document.getElementById('pdp-short');
        var full = document.getElementById('pdp-full');
        toggle.addEventListener('click', function () {
            var expanded = !full.classList.contains('hidden');
            full.classList.toggle('hidden');
            short.classList.toggle('hidden');
            toggle.textContent = expanded ? 'Details +' : 'Less -';
        });
    })();
</script>
@endsection
