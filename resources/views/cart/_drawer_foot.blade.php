@if (! empty($items))
    <div class="cd__foot-row">
        <span>Subtotal</span>
        <span>${{ number_format($total, 2) }}</span>
    </div>
    <p class="cd__foot-note">Shipping and taxes calculated at checkout.</p>
    <a href="{{ route('cart.index') }}" class="cd__checkout">Checkout</a>
@endif
