@extends('layouts.app')

@section('title', 'Verify your email — SHUT.UP')

@section('content')
<div class="max-w-[380px] mx-auto px-5 py-24">
    <h1 class="text-[20px] font-normal mb-2">Verify your email</h1>
    <p class="text-[12px] text-[#8c8c8c] mb-6">
        We sent a link to {{ auth()->user()->email }}. Open it to confirm this address. Until then,
        orders you placed as a guest with this email won't show up in your account.
    </p>

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button type="submit" class="w-full bg-[#111] text-white uppercase text-[11px] tracking-[0.14em] py-3 hover:opacity-80 transition-opacity">
            Resend verification email
        </button>
    </form>

    <p class="text-[11px] text-[#8c8c8c] mt-6">
        <a href="{{ route('account.show') }}" class="text-[#111] underline">Back to account</a>
    </p>
</div>
@endsection
