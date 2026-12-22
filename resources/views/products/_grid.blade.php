<div class="grid grid-cols-2 lg:grid-cols-4 gap-1 px-1">
    @foreach ($products as $product)
        <div class="group">
            <a href="{{ route('products.show', $product) }}" class="block relative overflow-hidden bg-white" style="aspect-ratio: 1000 / 1250;">
                @if (! empty($product->resolved_images))
                    <img src="{{ $product->resolved_images[0] }}" alt="{{ $product->title }}"
                         class="absolute inset-0 w-full h-full object-cover transition-opacity duration-300 {{ count($product->resolved_images) > 1 ? 'group-hover:opacity-0' : '' }}">
                    @if (count($product->resolved_images) > 1)
                        <img src="{{ $product->resolved_images[1] }}" alt=""
                             class="absolute inset-0 w-full h-full object-cover opacity-0 transition-opacity duration-300 group-hover:opacity-100">
                    @endif
                @endif
                @if ($product->isSoldOut())
                    <span class="absolute top-2 left-2 bg-white/90 text-[#111] text-[9px] uppercase tracking-[0.1em] px-2 py-1" data-sold-out-badge>Sold out</span>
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
