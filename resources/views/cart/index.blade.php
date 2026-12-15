@extends('layouts.app')

@section('title', 'Cart — PCMKR KH')

@section('content')
<div class="max-w-[900px] mx-auto px-5 pt-16 pb-20">
    <h1 class="text-[28px] font-medium tracking-[-0.01em] mb-10">Cart</h1>

    @if (empty($items))
        <p class="text-[13px] text-[#8c8c8c] mb-8">Your cart is empty.</p>
        <a href="{{ route('home') }}" class="text-[11px] uppercase tracking-[0.14em] underline underline-offset-4">Continue shopping</a>
    @else
        <div class="space-y-6 mb-10">
            @foreach ($items as $item)
                <div class="flex items-center gap-4 border-b border-[#e5e5e5] pb-6">
                    <div class="w-20 aspect-[4/5] bg-[#f4f4f4] overflow-hidden shrink-0">
                        @if (! empty($item['product']->images))
                            <img src="{{ $item['product']->images[0] }}" alt="" class="w-full h-full object-cover">
                        @endif
                    </div>
                    <div class="flex-1">
                        <p class="text-[13px] uppercase tracking-[0.08em]">{{ $item['product']->title }}</p>
                        @if ($item['size'])
                            <p class="text-[12px] text-[#8c8c8c]">Size: {{ $item['size'] }}</p>
                        @endif
                        <p class="text-[12px] text-[#8c8c8c]">Qty: {{ $item['quantity'] }}</p>
                    </div>
                    <p class="text-[13px]">${{ number_format($item['lineTotal'], 2) }}</p>
                    <form method="POST" action="{{ route('cart.remove', $item['key']) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] hover:text-[#111] underline underline-offset-4">
                            Remove
                        </button>
                    </form>
                </div>
            @endforeach
        </div>

        <div class="flex items-center justify-between mb-10">
            <p class="text-[13px] uppercase tracking-[0.1em]">Total</p>
            <p class="text-[16px]">${{ number_format($total, 2) }}</p>
        </div>

        <form method="POST" action="{{ route('cart.checkout') }}" class="space-y-4 max-w-[420px]">
            @csrf
            <input type="text" name="customer_name" required placeholder="Full name" value="{{ old('customer_name') }}"
                   class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
            <input type="email" name="customer_email" required placeholder="Email" value="{{ old('customer_email') }}"
                   class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
            <input type="text" name="address" required placeholder="Delivery address" value="{{ old('address') }}"
                   class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
            @error('customer_name') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
            @error('customer_email') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
            @error('address') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
            <button type="submit" class="px-10 py-3 text-[11px] uppercase tracking-[0.14em] border border-[#111] hover:bg-[#111] hover:text-white transition-colors">
                Place order
            </button>
        </form>
    @endif
</div>
@endsection
