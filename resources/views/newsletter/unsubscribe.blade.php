@extends('layouts.app')

@section('title', 'Unsubscribe — SHUT.UP')

@section('content')
<div class="max-w-[380px] mx-auto px-5 py-24">
    @if ($done)
        <h1 class="text-[20px] font-normal mb-3">You're unsubscribed</h1>
        <p class="text-[13px] text-[#8c8c8c] mb-6">You won't receive any more newsletters from us. Changed your mind? You can sign up again from the footer at any time.</p>
        <a href="{{ route('home') }}" class="text-[11px] uppercase tracking-[0.14em] underline underline-offset-4">Back to the shop</a>
    @else
        <h1 class="text-[20px] font-normal mb-3">Unsubscribe</h1>
        <p class="text-[13px] text-[#8c8c8c] mb-6">Stop sending newsletters to <span class="text-[#111]">{{ $subscriber->email }}</span>?</p>

        <form method="POST" action="{{ request()->fullUrl() }}" class="flex flex-col gap-3">
            @csrf
            <button type="submit" class="bg-[#111] text-white uppercase text-[11px] tracking-[0.14em] py-3 hover:opacity-80 transition-opacity">
                Yes, unsubscribe me
            </button>
            <a href="{{ route('home') }}" class="text-center text-[11px] uppercase tracking-[0.14em] underline underline-offset-4">Keep me subscribed</a>
        </form>
    @endif
</div>
@endsection
