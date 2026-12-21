@extends('layouts.app')

@section('title', 'Contact — SHUT.UP')

@section('content')
<div class="max-w-[860px] mx-auto px-5 pt-20 pb-20">
    <h1 class="text-[28px] font-medium tracking-[-0.01em] mb-8">Contact</h1>

    <div class="text-[12px] leading-[2] text-[#333] mb-12">
        <h2 class="text-[12px] font-medium uppercase tracking-[0.1em] mb-2">Get in touch</h2>
        <p>
            SHUT.UP<br>
            Cambokicks, St 310, Phnom Penh, Cambodia<br>
            Email: local@shutup.art<br>
            Phone: +855 99 564 942<br>
            Instagram: <a href="https://www.instagram.com/shut.up_xyz" target="_blank" rel="noreferrer" class="underline hover:opacity-60">@shut.up_xyz</a>
        </p>
    </div>

    <form method="POST" action="{{ route('contact.store') }}" class="space-y-4 max-w-[480px]">
        @csrf
        <input type="text" name="name" required placeholder="Name" value="{{ old('name') }}"
               class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
        <input type="email" name="email" required placeholder="Email" value="{{ old('email') }}"
               class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">
        <textarea name="message" required rows="5" placeholder="Message"
                  class="w-full border border-[#e5e5e5] px-4 py-3 text-[12px] outline-none focus:border-[#111]">{{ old('message') }}</textarea>
        @error('name') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
        @error('email') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
        @error('message') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
        <button type="submit" class="px-6 py-3 text-[11px] uppercase tracking-[0.14em] border border-[#111] hover:bg-[#111] hover:text-white transition-colors">
            Send message
        </button>
    </form>
</div>
@endsection
