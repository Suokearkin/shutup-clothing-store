@extends('layouts.app')

@section('title', 'Account — SHUT.UP')

@section('content')
<div class="max-w-[420px] mx-auto px-5 py-24">
    <h1 class="text-[20px] font-normal mb-6">Account</h1>

    <p class="text-[13px] mb-1">{{ auth()->user()->name }}</p>
    <p class="text-[13px] text-[#8c8c8c] mb-8">{{ auth()->user()->email }}</p>

    <a href="{{ route('cart.index') }}" class="block text-[11px] uppercase tracking-[0.1em] py-2 border-b border-[#eee] hover:opacity-60">Bag</a>
    <a href="{{ route('home') }}" class="block text-[11px] uppercase tracking-[0.1em] py-2 border-b border-[#eee] hover:opacity-60">Continue shopping</a>
    @if (auth()->user()->is_admin)
        <a href="{{ route('admin.dashboard') }}" class="block text-[11px] uppercase tracking-[0.1em] py-2 border-b border-[#eee] hover:opacity-60">Admin panel</a>
    @endif

    <h2 class="text-[13px] uppercase tracking-[0.1em] text-[#8c8c8c] mt-10 mb-3">Order history</h2>

    @if ($orders->isEmpty())
        <p class="text-[13px] text-[#8c8c8c]">You haven't placed any orders yet.</p>
    @else
        <ul>
            @foreach ($orders as $order)
                <li class="flex items-center justify-between py-3 border-b border-[#eee] text-[13px]">
                    <div>
                        <span class="block">Order #{{ $order->id }}</span>
                        <span class="block text-[11px] text-[#8c8c8c]">{{ $order->created_at->format('M j, Y') }} &middot; {{ ucfirst($order->status) }}</span>
                    </div>
                    <span>${{ number_format($order->total, 2) }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('logout') }}" class="mt-6">
        @csrf
        <button type="submit" class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] hover:text-[#111]">Log out</button>
    </form>
</div>
@endsection
