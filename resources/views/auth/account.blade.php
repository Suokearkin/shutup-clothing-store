@extends('layouts.app')

@section('title', 'Account — SHUT.UP')

@section('content')
<div class="max-w-[420px] mx-auto px-5 py-24">
    <h1 class="text-[20px] font-normal mb-6">Account</h1>

    <p class="text-[13px] mb-1">{{ auth()->user()->name }}</p>
    <p class="text-[13px] text-[#8c8c8c] mb-8">{{ auth()->user()->email }}</p>

    @unless (auth()->user()->hasVerifiedEmail())
        <div class="border border-[#e5e5e5] bg-[#fafafa] px-4 py-3 mb-8" role="status" id="verify-banner">
            <p class="text-[12px] mb-3">
                Your email isn't verified yet. Verify it to see orders you placed as a guest with this address.
            </p>
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="text-[11px] uppercase tracking-[0.1em] underline hover:opacity-60">Resend verification email</button>
            </form>
        </div>
    @endunless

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

    <h2 class="text-[13px] uppercase tracking-[0.1em] text-[#8c8c8c] mt-10 mb-3">Change password</h2>

    @if ($errors->any())
        <div class="bg-red-50 text-red-700 text-[11px] uppercase tracking-[0.05em] px-3 py-2 mb-4">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('account.password') }}" class="flex flex-col gap-4" id="change-password-form">
        @csrf
        @method('PUT')
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Current password</label>
            <input type="password" name="current_password" required autocomplete="current-password" class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">New password (min 8 characters)</label>
            <input type="password" name="password" required autocomplete="new-password" class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Confirm new password</label>
            <input type="password" name="password_confirmation" required autocomplete="new-password" class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <button type="submit" class="bg-[#111] text-white uppercase text-[11px] tracking-[0.14em] py-3 hover:opacity-80 transition-opacity">
            Change password
        </button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-6">
        @csrf
        <button type="submit" class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] hover:text-[#111]">Log out</button>
    </form>
</div>
@endsection
