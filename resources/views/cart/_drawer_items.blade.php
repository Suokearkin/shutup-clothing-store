@if (empty($items))
    <div class="cd__empty">
        <p>Your cart is empty.</p>
        <a href="{{ route('home') }}">Continue shopping</a>
    </div>
@else
    <ul class="cd__items">
        @foreach ($items as $item)
            <li class="cd__item" data-cd-key="{{ $item['key'] }}">
                <a class="cd__img" href="{{ route('products.show', $item['product']) }}">
                    @if (! empty($item['product']->resolved_images))
                        <img src="{{ $item['product']->resolved_images[0] }}" alt="{{ $item['product']->title }}">
                    @endif
                </a>
                <div class="cd__info">
                    <a class="cd__name" href="{{ route('products.show', $item['product']) }}">{{ $item['product']->title }}</a>
                    @if ($item['size'])
                        <span class="cd__variant">{{ $item['size'] }}</span>
                    @endif
                    <div class="cd__row">
                        <div class="cd__qty" data-cd-key="{{ $item['key'] }}">
                            <button type="button" class="cd__qty-btn" data-cd-qty="{{ $item['quantity'] - 1 }}" aria-label="Decrease">&minus;</button>
                            <span class="cd__qty-val">{{ $item['quantity'] }}</span>
                            <button type="button" class="cd__qty-btn" data-cd-qty="{{ $item['quantity'] + 1 }}" aria-label="Increase">+</button>
                        </div>
                        <span class="cd__price">${{ number_format($item['lineTotal'], 2) }}</span>
                    </div>
                </div>
                <button type="button" class="cd__remove" data-cd-key="{{ $item['key'] }}" aria-label="Remove {{ $item['product']->title }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M5 7h14M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"></path></svg>
                </button>
            </li>
        @endforeach
    </ul>
    @php
        $freeShippingAt = \App\Services\CartService::FREE_SHIPPING_THRESHOLD;
        $pct = min(100, ($total / $freeShippingAt) * 100);
        $remaining = max(0, $freeShippingAt - $total);
    @endphp
    @if ($total > 0)
    <div class="cd__ship">
        <p class="cd__ship-text">
            @if ($remaining > 0)
                ${{ number_format($remaining, 2) }} away from free shipping
            @else
                You&rsquo;ve unlocked free shipping
            @endif
        </p>
        <div class="cd__bar"><span style="width: {{ $pct }}%"></span></div>
    </div>
    @endif
@endif
