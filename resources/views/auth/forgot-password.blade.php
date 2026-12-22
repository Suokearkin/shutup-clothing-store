@extends('layouts.app')

@section('title', 'Forgot password — SHUT.UP')

@section('content')
<div class="max-w-[380px] mx-auto px-5 py-24">
    <h1 class="text-[20px] font-normal mb-2">Forgot password</h1>
    <p class="text-[12px] text-[#8c8c8c] mb-6">Enter your email and we'll send you a link to choose a new password.</p>

    @if ($errors->any())
        <div class="bg-red-50 text-red-700 text-[11px] uppercase tracking-[0.05em] px-3 py-2 mb-4">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4">
        @csrf
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Email</label>
            <input type="email" name="email" value="{{ old('email') }}" required autofocus class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <button type="submit" class="bg-[#111] text-white uppercase text-[11px] tracking-[0.14em] py-3 hover:opacity-80 transition-opacity">
            Send reset link
        </button>
    </form>

    <p class="text-[11px] text-[#8c8c8c] mt-6">
        <a href="{{ route('login') }}" class="text-[#111] underline">Back to login</a>
    </p>
</div>
@endsection
