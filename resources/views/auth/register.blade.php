@extends('layouts.app')

@section('title', 'Create Account — PCMKR KH')

@section('content')
<div class="max-w-[380px] mx-auto px-5 py-24">
    <h1 class="text-[20px] font-normal mb-6">Create Account</h1>

    @if ($errors->any())
        <div class="bg-red-50 text-red-700 text-[11px] uppercase tracking-[0.05em] px-3 py-2 mb-4">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('register.attempt') }}" class="flex flex-col gap-4">
        @csrf
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Name</label>
            <input type="text" name="name" value="{{ old('name') }}" required autofocus
                   class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Email</label>
            <input type="email" name="email" value="{{ old('email') }}" required
                   class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Password</label>
            <input type="password" name="password" required
                   class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Confirm Password</label>
            <input type="password" name="password_confirmation" required
                   class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <button type="submit" class="bg-[#111] text-white uppercase text-[11px] tracking-[0.14em] py-3 hover:opacity-80 transition-opacity">
            Create account
        </button>
    </form>

    <p class="text-[11px] text-[#8c8c8c] mt-6">
        Already have an account? <a href="{{ route('login') }}" class="text-[#111] underline">Log in</a>
    </p>
</div>
@endsection
