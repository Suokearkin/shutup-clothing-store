<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'PCMKR KH')</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-white text-[#111] min-h-screen flex flex-col">

    <header class="border-b border-[#e5e5e5]">
        <div class="max-w-[1200px] mx-auto px-5 py-4 flex items-center justify-between">
            <a href="{{ route('home') }}" class="text-[13px] font-medium uppercase tracking-[0.2em]">PCMKR KH</a>
            <nav class="flex items-center gap-6 text-[11px] uppercase tracking-[0.14em]">
                <a href="{{ route('home') }}" class="hover:opacity-60">Shop</a>
                <a href="{{ route('pages.shipping') }}" class="hover:opacity-60">Shipping</a>
                <a href="{{ route('pages.contact') }}" class="hover:opacity-60">Contact</a>
                <a href="{{ route('cart.index') }}" class="hover:opacity-60">Cart</a>
            </nav>
        </div>
    </header>

    @if (session('status'))
        <div class="bg-[#f4f4f4] text-[11px] uppercase tracking-[0.1em] text-center py-2">
            {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="bg-red-50 text-red-700 text-[11px] uppercase tracking-[0.1em] text-center py-2">
            {{ session('error') }}
        </div>
    @endif

    <main class="flex-1">
        @yield('content')
    </main>

    <footer class="border-t border-[#e5e5e5] mt-auto">
        <div class="max-w-[1200px] mx-auto px-5 py-6 flex flex-col md:flex-row items-center justify-between gap-4">
            <nav class="flex flex-wrap items-center gap-5 text-[11px] uppercase tracking-[0.14em]">
                <a href="{{ route('pages.shipping') }}" class="hover:opacity-60">Shipping</a>
                <a href="{{ route('pages.contact') }}" class="hover:opacity-60">Contact</a>
                <a href="https://www.instagram.com/pcmkr.art" target="_blank" rel="noreferrer" class="hover:opacity-60">Instagram</a>
                <a href="{{ route('pages.terms') }}" class="hover:opacity-60">Terms</a>
            </nav>
            <p class="text-[9px] tracking-[0.1em] text-[#8c8c8c]">&copy; {{ date('Y') }}, PCMKR KH</p>
            <form method="POST" action="{{ route('newsletter.store') }}" class="flex items-center border border-[#e5e5e5] rounded-lg overflow-hidden" style="width: 280px; max-width: 86vw;">
                @csrf
                <input type="email" name="email" required placeholder="Email" class="flex-1 min-w-0 px-3 py-2 text-[11px] outline-none">
                <button type="submit" class="shrink-0 text-[10px] uppercase tracking-[0.14em] px-3 py-2 hover:opacity-60">Submit</button>
            </form>
        </div>
    </footer>

</body>
</html>
