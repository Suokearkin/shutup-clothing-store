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

    <form method="POST" action="{{ route('logout') }}" class="mt-6">
        @csrf
        <button type="submit" class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] hover:text-[#111]">Log out</button>
    </form>
</div>
@endsection
