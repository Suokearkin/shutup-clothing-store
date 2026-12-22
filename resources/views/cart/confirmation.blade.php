@extends('layouts.app')

@section('title', 'Order confirmed — SHUT.UP')

@if ($order->status === 'pending_payment')
    @push('head')
        {{-- The payment webhook flips this order on its own; pick that up without a manual refresh. --}}
        <meta http-equiv="refresh" content="10">
    @endpush
@endif

@section('content')
<div class="max-w-[600px] mx-auto px-5 pt-20 pb-20 text-center">
    @if ($order->status === 'pending_payment')
        <h1 class="text-[24px] font-medium tracking-[-0.01em] mb-4">Waiting for your payment</h1>
        <p class="text-[13px] text-[#8c8c8c] mb-8" id="payment-pending">
            Order #{{ $order->id }} is reserved for you while the payment goes through. If you've just paid,
            refresh this page in a few seconds. If you left the payment page, the order is cancelled
            automatically after about half an hour and the items go back on sale.
        </p>
    @elseif ($order->status === 'cancelled' && ! $order->paid_at)
        <h1 class="text-[24px] font-medium tracking-[-0.01em] mb-4">Order cancelled</h1>
        <p class="text-[13px] text-[#8c8c8c] mb-8" id="payment-cancelled">
            Order #{{ $order->id }} was not paid and has been cancelled. Nothing was charged.
        </p>
    @elseif ($order->paid_at)
        <h1 class="text-[24px] font-medium tracking-[-0.01em] mb-4">Thank you, {{ $order->customer_name }}</h1>
        <p class="text-[13px] text-[#8c8c8c] mb-8" id="payment-received">
            Payment received. Your order #{{ $order->id }} has been placed and a confirmation is on its way to {{ $order->customer_email }}.
        </p>
    @else
        <h1 class="text-[24px] font-medium tracking-[-0.01em] mb-4">Thank you, {{ $order->customer_name }}</h1>
        <p class="text-[13px] text-[#8c8c8c] mb-8">
            Your order #{{ $order->id }} has been placed. This is a demo checkout — no payment was taken and nothing will be shipped.
        </p>
    @endif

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
