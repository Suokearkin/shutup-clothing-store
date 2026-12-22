@extends('layouts.app')

@section('title', 'Checkout — SHUT.UP')

@section('content')
<div class="pt-16 pb-20">
    @if (empty($items))
        <div class="max-w-[900px] mx-auto px-5">
            <h1 class="text-[13px] uppercase tracking-[0.1em] font-medium mb-6">Your cart is empty</h1>
            <a href="{{ route('home') }}" class="text-[11px] uppercase tracking-[0.14em] underline underline-offset-4">Continue shopping</a>
        </div>
    @else
        <div class="max-w-[1100px] mx-auto px-5 grid lg:grid-cols-2 gap-12">
            <div class="order-2 lg:order-1">
                <h1 class="text-[20px] font-medium tracking-[-0.01em] mb-8">Checkout</h1>

                <form method="POST" action="{{ route('cart.checkout') }}" class="space-y-10">
                    @csrf

                    <section>
                        <div class="flex items-center justify-between mb-3">
                            <h2 class="text-[13px] uppercase tracking-[0.1em] font-medium">Contact</h2>
                            <a href="{{ route('login') }}" class="text-[11px] uppercase tracking-[0.1em] underline underline-offset-4">Sign in</a>
                        </div>
                        <input type="email" name="customer_email" required placeholder="Email" value="{{ old('customer_email') }}"
                               class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
                        @error('customer_email') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                    </section>

                    <section>
                        <h2 class="text-[13px] uppercase tracking-[0.1em] font-medium mb-3">Delivery</h2>
                        <div class="space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <input type="text" name="first_name" required placeholder="First name" value="{{ old('first_name') }}"
                                       class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
                                <input type="text" name="last_name" required placeholder="Last name" value="{{ old('last_name') }}"
                                       class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
                            </div>
                            <input type="text" name="address" required placeholder="Address" value="{{ old('address') }}"
                                   class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
                            <div class="grid grid-cols-2 gap-3">
                                <input type="text" name="city" required placeholder="City" value="{{ old('city') }}"
                                       class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
                                <input type="text" name="postal_code" placeholder="Postal code (optional)" value="{{ old('postal_code') }}"
                                       class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
                            </div>
                            <input type="text" name="phone" placeholder="Phone (optional)" value="{{ old('phone') }}"
                                   class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
                            @error('first_name') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
                            @error('last_name') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
                            @error('address') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
                            @error('city') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </section>

                    <section>
                        <h2 class="text-[13px] uppercase tracking-[0.1em] font-medium mb-3">Shipping method</h2>
                        <div class="border border-[#111] bg-[#f7f7f7] rounded px-4 py-3 flex items-center justify-between text-[12px]">
                            <div>
                                <p class="font-medium">Standard</p>
                                <p class="text-[#8c8c8c]">3 to 5 business days</p>
                            </div>
                            <span>{{ $shipping > 0 ? '$' . number_format($shipping, 2) : 'Free' }}</span>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-[13px] uppercase tracking-[0.1em] font-medium mb-1">Payment</h2>
                        <p class="text-[11px] text-[#8c8c8c] mb-3">All transactions are secure and encrypted.</p>
                        <div class="border border-[#111] bg-[#f7f7f7] rounded px-4 py-3 text-[12px] font-medium" id="payment-method">
                            @if ($payByCard)
                                Pay by card on Stripe's secure page. You'll be taken there after this step.
                            @else
                                Pay on delivery (demo checkout &mdash; no real payment is processed)
                            @endif
                        </div>
                    </section>

                    <button type="submit" class="w-full py-4 text-[11px] uppercase tracking-[0.14em] bg-[#111] text-white hover:opacity-85 transition-opacity">
                        {{ $payByCard ? 'Continue to payment' : 'Place order' }}
                    </button>
                </form>
            </div>

            <div class="order-1 lg:order-2">
                <div class="bg-[#f7f7f7] rounded p-5 lg:sticky lg:top-24">
                    <ul class="space-y-4 mb-5">
                        @foreach ($items as $item)
                            <li class="flex items-center gap-3">
                                <div class="relative shrink-0">
                                    <div class="w-14 aspect-[4/5] bg-[#e9e9e9] overflow-hidden rounded">
                                        @if (! empty($item['product']->resolved_images))
                                            <img src="{{ $item['product']->resolved_images[0] }}" alt="" class="w-full h-full object-cover">
                                        @endif
                                    </div>
                                    <span class="absolute -top-2 -right-2 w-5 h-5 rounded-full bg-[#8c8c8c] text-white text-[10px] flex items-center justify-center">{{ $item['quantity'] }}</span>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-[12px] uppercase tracking-[0.03em] truncate">{{ $item['product']->title }}</p>
                                    @if ($item['size'])
                                        <p class="text-[11px] text-[#8c8c8c]">{{ $item['size'] }}</p>
                                    @endif
                                </div>
                                <p class="text-[12px] shrink-0">${{ number_format($item['lineTotal'], 2) }}</p>
                                <form method="POST" action="{{ route('cart.remove', $item['key']) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-[#8c8c8c] hover:text-[#111]" aria-label="Remove {{ $item['product']->title }}">&times;</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>

                    <div class="border-t border-[#e0e0e0] pt-4 space-y-2 text-[12px]">
                        <div class="flex items-center justify-between">
                            <span class="text-[#8c8c8c]">Subtotal</span>
                            <span>${{ number_format($total, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-[#8c8c8c]">Shipping</span>
                            <span>{{ $shipping > 0 ? '$' . number_format($shipping, 2) : 'Free' }}</span>
                        </div>
                        <div class="flex items-center justify-between text-[15px] font-medium pt-2 border-t border-[#e0e0e0]">
                            <span>Total</span>
                            <span>USD ${{ number_format($total + $shipping, 2) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
