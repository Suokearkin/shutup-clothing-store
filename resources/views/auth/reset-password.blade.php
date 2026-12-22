@extends('layouts.app')

@section('title', 'Reset password — SHUT.UP')

@section('content')
<div class="max-w-[380px] mx-auto px-5 py-24">
    <h1 class="text-[20px] font-normal mb-6">Choose a new password</h1>

    @if ($errors->any())
        <div class="bg-red-50 text-red-700 text-[11px] uppercase tracking-[0.05em] px-3 py-2 mb-4">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Email</label>
            <input type="email" name="email" value="{{ old('email', $email) }}" required class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">New password (min 8 characters)</label>
            <input type="password" name="password" required autofocus class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Confirm new password</label>
            <input type="password" name="password_confirmation" required class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <button type="submit" class="bg-[#111] text-white uppercase text-[11px] tracking-[0.14em] py-3 hover:opacity-80 transition-opacity">
            Reset password
        </button>
    </form>
</div>
@endsection
