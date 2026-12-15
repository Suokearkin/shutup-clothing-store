@extends('layouts.app')

@section('title', 'Order confirmed — PCMKR KH')

@section('content')
<div class="max-w-[600px] mx-auto px-5 pt-20 pb-20 text-center">
    <h1 class="text-[24px] font-medium tracking-[-0.01em] mb-4">Thank you, {{ $order->customer_name }}</h1>
    <p class="text-[13px] text-[#8c8c8c] mb-8">
        Your order #{{ $order->id }} has been placed. This is a demo checkout — no payment was taken and nothing will be shipped.
    </p>

    <div class="text-left border border-[#e5e5e5] p-6 space-y-2 mb-10">
        @foreach ($order->items as $item)
            <div class="flex justify-between text-[12px]">
                <span>{{ $item->title }} @if($item->size) ({{ $item->size }}) @endif &times; {{ $item->quantity }}</span>
                <span>${{ number_format($item->price * $item->quantity, 2) }}</span>
            </div>
        @endforeach
        <div class="flex justify-between text-[13px] pt-2 border-t border-[#e5e5e5] font-medium">
            <span>Total</span>
            <span>${{ number_format($order->total, 2) }}</span>
        </div>
    </div>

    <a href="{{ route('home') }}" class="text-[11px] uppercase tracking-[0.14em] underline underline-offset-4">Continue shopping</a>
</div>
@endsection
