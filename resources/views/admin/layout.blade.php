<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin — SHUT.UP')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; }
    </style>
</head>
<body class="bg-white text-[#111] min-h-screen flex flex-col">

    <header class="border-b border-[#eee] px-6 py-3 flex flex-wrap items-center justify-between gap-y-2">
        <div class="flex flex-wrap items-center gap-4 md:gap-8">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3">
                <img src="{{ asset('images/shutup-logo.png') }}" alt="SHUT.UP" style="height: 32px; width: auto; object-fit: contain;">
                <span class="text-[11px] font-medium uppercase tracking-[0.1em] text-[#8c8c8c]">Admin</span>
            </a>
            <nav class="flex flex-wrap items-center gap-4 md:gap-6">
                <a href="{{ route('admin.dashboard') }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60 {{ request()->routeIs('admin.dashboard') ? 'border-b border-[#E8336D]' : '' }}">Dashboard</a>
                <a href="{{ route('admin.products.index') }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60 {{ request()->routeIs('admin.products.*') ? 'border-b border-[#E8336D]' : '' }}">Products</a>
                <a href="{{ route('admin.orders.index') }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60 {{ request()->routeIs('admin.orders.*') ? 'border-b border-[#E8336D]' : '' }}">Orders</a>
                <a href="{{ route('admin.contact-messages.index') }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60 {{ request()->routeIs('admin.contact-messages.*') ? 'border-b border-[#E8336D]' : '' }}">Messages</a>
                <a href="{{ route('admin.subscribers.index') }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60 {{ request()->routeIs('admin.subscribers.*') ? 'border-b border-[#E8336D]' : '' }}">Subscribers</a>
            </nav>
        </div>
        <div class="flex items-center gap-6">
            <a href="{{ route('home') }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60">Back to site</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] hover:text-[#111]">Logout</button>
            </form>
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

    <main class="flex-1 px-6 py-8">
        @yield('content')
    </main>

</body>
</html>
