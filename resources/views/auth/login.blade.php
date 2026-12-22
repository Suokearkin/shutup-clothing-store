@extends('layouts.app')

@section('title', 'Login — SHUT.UP')

@section('content')
<div class="max-w-[380px] mx-auto px-5 py-24">
    <h1 class="text-[20px] font-normal mb-6">Login</h1>

    @if ($errors->any())
        <div class="bg-red-50 text-red-700 text-[11px] uppercase tracking-[0.05em] px-3 py-2 mb-4">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('login.attempt') }}" class="flex flex-col gap-4">
        @csrf
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Email</label>
            <input type="email" name="email" value="{{ old('email') }}" required autofocus
                   class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Password</label>
            <input type="password" name="password" required
                   class="w-full border border-[#e5e5e5] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
        </div>
        <label class="flex items-center gap-2 text-[11px] text-[#8c8c8c]">
            <input type="checkbox" name="remember">
            Remember me
        </label>
        <button type="submit" class="bg-[#111] text-white uppercase text-[11px] tracking-[0.14em] py-3 hover:opacity-80 transition-opacity">
            Log in
        </button>
    </form>

    <p class="text-[11px] text-[#8c8c8c] mt-6">
        <a href="{{ route('password.request') }}" class="text-[#111] underline">Forgot your password?</a>
    </p>

    <p class="text-[11px] text-[#8c8c8c] mt-2">
        No account? <a href="{{ route('register') }}" class="text-[#111] underline">Create one</a>
    </p>
</div>
@endsection
