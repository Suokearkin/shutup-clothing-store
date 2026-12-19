<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'PCMKR KH')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; }
        .site-header {
            position: fixed; top: 0; left: 0; right: 0; z-index: 40;
            height: 64px; padding: 0 24px;
            display: flex; align-items: center; justify-content: space-between;
            transition: background-color .3s, border-color .3s, color .3s;
        }
        .site-header.is-transparent { background: transparent; color: #fff; }
        .site-header.is-solid { background: rgba(255,255,255,.95); backdrop-filter: blur(4px); border-bottom: 1px solid #eee; color: #111; }
        .site-header a, .site-header button { color: inherit; }
        .logo-fly { height: 28px; width: auto; display: inline-block; perspective: 200px; }
        .logo-fly__wing { transform-box: fill-box; animation: logo-flap 2.2s ease-in-out infinite; }
        .logo-fly__wing--left { transform-origin: 100% 50%; }
        .logo-fly__wing--right { transform-origin: 0% 50%; animation-name: logo-flap-right; }
        @keyframes logo-flap {
            0%, 100% { transform: scaleX(1) rotateY(0deg); }
            50% { transform: scaleX(0.94) rotateY(10deg); }
        }
        @keyframes logo-flap-right {
            0%, 100% { transform: scaleX(1) rotateY(0deg); }
            50% { transform: scaleX(0.94) rotateY(-10deg); }
        }
        .sidebar-drawer { position: fixed; inset: 0; z-index: 100; visibility: hidden; pointer-events: none; }
        .sidebar-drawer.is-open { visibility: visible; }
        .sidebar-drawer__overlay { position: absolute; inset: 0; background: rgba(0,0,0,.35); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); opacity: 0; transition: opacity .3s; pointer-events: none; }
        .sidebar-drawer.is-open .sidebar-drawer__overlay { opacity: 1; pointer-events: auto; }
        .sidebar-drawer__panel { position: absolute; inset: 0; color: #fff; padding: 24px; display: flex; flex-direction: column; opacity: 0; transition: opacity .3s; pointer-events: none; }
        .sidebar-drawer.is-open .sidebar-drawer__panel { opacity: 1; pointer-events: none; }
        .sidebar-drawer__panel > * { pointer-events: auto; }
        .sidebar-drawer__link { display: block; padding: 8px 0; font-size: 12px; letter-spacing: .14em; text-transform: uppercase; color: #fff; }
        .sidebar-drawer__close { position: absolute; top: 24px; right: 24px; color: #fff; }
        .sidebar-drawer__email-row { display: flex; align-items: center; gap: 8px; border-top: 1px solid rgba(255,255,255,.25); padding-top: 14px; }
        .sidebar-drawer__email-input { flex: 1; background: transparent; border: none; outline: none; color: #fff; font-size: 10px; text-transform: uppercase; letter-spacing: .1em; }
        .sidebar-drawer__email-input::placeholder { color: rgba(255,255,255,.5); }
        .sidebar-drawer__email-btn { font-size: 10px; text-transform: uppercase; letter-spacing: .1em; color: #fff; white-space: nowrap; }
        .sidebar-drawer__email-consent { display: flex; align-items: flex-start; gap: 8px; font-size: 10px; color: rgba(255,255,255,.7); margin-top: 10px; }
        .search-drawer { position: fixed; inset: 0; z-index: 110; visibility: hidden; }
        .search-drawer.is-open { visibility: visible; }
        .search-drawer__overlay { position: absolute; inset: 0; background: rgba(0,0,0,.4); opacity: 0; transition: opacity .25s; }
        .search-drawer.is-open .search-drawer__overlay { opacity: 1; }
        .search-drawer__panel { position: absolute; top: 0; left: 0; right: 0; background: #fff; color: #111; padding: 24px; max-height: 80vh; overflow-y: auto; transform: translateY(-100%); transition: transform .3s ease; }
        .search-drawer.is-open .search-drawer__panel { transform: translateY(0); }
        .search-drawer__input-wrap { display: flex; align-items: center; gap: 10px; border-bottom: 1px solid #111; padding-bottom: 10px; }
        .search-drawer__input { flex: 1; border: none; outline: none; font-size: 15px; }
        .search-drawer__input::-webkit-search-cancel-button,
        .search-drawer__input::-webkit-search-decoration { -webkit-appearance: none; appearance: none; display: none; }
        .search-drawer__result-item { display: flex; align-items: center; gap: 12px; padding: 10px 0; border-bottom: 1px solid #f0f0f0; }
        .search-drawer__result-img { width: 48px; height: 48px; object-fit: cover; background: #f5f5f5; }
        .search-drawer__result-title { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; flex: 1; }
        .search-drawer__result-price { font-size: 11px; color: #a4a4a4; }

        .cart-drawer { position: fixed; inset: 0; z-index: 120; visibility: hidden; }
        .cart-drawer.is-open { visibility: visible; }
        .cart-drawer__overlay { position: absolute; inset: 0; background: rgba(0,0,0,.4); opacity: 0; transition: opacity .3s; }
        .cart-drawer.is-open .cart-drawer__overlay { opacity: 1; }
        .cart-drawer__panel { position: absolute; top: 0; right: 0; bottom: 0; width: 100%; max-width: 420px; background: #fff; color: #111; display: flex; flex-direction: column; transform: translateX(100%); transition: transform .35s ease; }
        .cart-drawer.is-open .cart-drawer__panel { transform: translateX(0); }
        .cart-drawer__head { display: flex; align-items: center; justify-content: space-between; padding: 20px 20px 16px; }
        .cart-drawer__head h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .1em; font-weight: 500; }
        .cart-drawer__head h2 span { color: #999; font-weight: 400; }
        .cart-drawer__close { color: #111; }
        .cart-drawer__reserve { display: flex; align-items: center; justify-content: center; gap: 8px; background: #f4f1ea; font-size: 11px; text-transform: uppercase; letter-spacing: .08em; padding: 10px 16px; }
        .cart-drawer__body { flex: 1; overflow-y: auto; padding: 8px 20px 16px; }
        .cd__empty { padding: 40px 0; text-align: center; font-size: 12px; color: #8c8c8c; }
        .cd__empty a { display: inline-block; margin-top: 10px; text-decoration: underline; text-underline-offset: 3px; color: #111; text-transform: uppercase; font-size: 11px; letter-spacing: .1em; }
        .cd__items { border-top: 1px solid #f0f0f0; }
        .cd__item { display: flex; align-items: flex-start; gap: 16px; padding: 20px 24px 20px 0; border-bottom: 1px solid #f0f0f0; position: relative; }
        .cd__img { width: 72px; aspect-ratio: 4/5; background: #f4f4f4; display: block; overflow: hidden; flex-shrink: 0; }
        .cd__img img { width: 100%; height: 100%; object-fit: cover; }
        .cd__info { flex: 1; min-width: 0; }
        .cd__name { display: block; font-size: 12px; text-transform: uppercase; letter-spacing: .06em; color: #111; }
        .cd__variant { display: block; font-size: 11px; color: #999; margin-top: 2px; }
        .cd__row { display: flex; align-items: center; justify-content: space-between; margin-top: 10px; }
        .cd__qty { display: flex; align-items: center; gap: 12px; border: 1px solid #e5e5e5; border-radius: 999px; padding: 4px 10px; }
        .cd__qty-btn { font-size: 13px; width: 14px; }
        .cd__qty-val { font-size: 12px; min-width: 12px; text-align: center; }
        .cd__price { font-size: 12px; }
        .cd__remove { position: absolute; top: 20px; right: 0; width: 18px; height: 18px; color: #999; }
        .cd__remove svg { width: 100%; height: 100%; }
        .cd__remove:hover { color: #111; }
        .cd__ship { margin-top: 20px; }
        .cd__ship-text { font-size: 11px; text-align: center; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 8px; }
        .cd__bar { height: 3px; border-radius: 999px; background: #eee; overflow: hidden; }
        .cd__bar span { display: block; height: 100%; background: #111; transition: width .3s ease; }
        .cart-drawer__foot { border-top: 1px solid #eee; padding: 16px 20px 20px; }
        .cd__foot-row { display: flex; align-items: center; justify-content: space-between; font-size: 13px; text-transform: uppercase; letter-spacing: .06em; margin-bottom: 6px; }
        .cd__foot-note { font-size: 11px; color: #8c8c8c; margin-bottom: 12px; }
        .cd__checkout { display: block; text-align: center; background: #111; color: #fff; padding: 14px; font-size: 11px; text-transform: uppercase; letter-spacing: .1em; border-radius: 999px; }
        .cd__checkout:hover { opacity: .85; }
    </style>
</head>
<body class="bg-white text-[#111] min-h-screen flex flex-col">

    @php $isHome = request()->routeIs('home'); @endphp

    <header class="site-header {{ $isHome ? 'is-transparent' : 'is-solid' }}" id="site-header">
        <div class="min-w-[90px] flex items-center relative">
            <button type="button" id="menu-toggle" class="text-[11px] font-medium uppercase tracking-[0.18em] hover:opacity-60 transition-opacity" aria-expanded="false" aria-controls="menu-drawer">Menu</button>
        </div>
        <a href="{{ route('home') }}" class="absolute left-1/2 -translate-x-1/2" aria-label="PCMKR KH — home">
            @php $flyPath = 'M451.9,290.7h0c7.9,1.3,9.9,11.7,3,15.8l-6.5,3.9c-7.1,7.3-14.6,13.6-22.8,19.5l-12.8,9.3-7,5.5-9.8,8.7c-5.5,4.9-10,10.7-13.3,17.3l-12,23.8c-10.7,21.2-34.5,37-58.5,38.9-1.2,0-2.9-.8-3.3-1.6-1.6-3,4.6-9.2,8.4-12.8s16.9-18.2,14.6-23.7c-2.4-5.9-6.9-8.6-12.9-10.4-11.4-3.3-28.5,4.3-38.9,10.1s-32.6,19.6-35.8,32c-1.4,5.5,2.3,9.6,7.7,11.5l7.7,2.8c14,5.1,27.5,11.6,40.1,19.4l29.2,18c9.9,6.1,11.6,8,19.2,17,8.1,9.7,12.8,21.5,11.8,34.2s-7.1,23.7-17.7,30.1-15.6,5.4-24,4c-21.8-3.6-40.9-24.7-50.9-43.4l-5.3-9.8-5.2-12c-.7-1.6,0-3.5,1.7-4s4,.9,5.3,2.2l14.4,14.1c5.8,5.7,12.1,10.6,19.8,13.6l8.1,2.3c2.9.8,6.4-.3,8-3,4.4-7.6-6-21.6-12.2-27.7l-11.7-11.3c-4-3.8-.7-2.4-5.2-5.4-11.1-7.4-19.5-2.8-29.2-7.2-3.8-1.7-7-4-8.7-7.9l-5.6-12.9c-4.3-7.9-11.2-13.7-18.2-19.2s-6.3-3.1-7-1.3,0,1.9.4,2.4c4.9,6.3,10.1,14.2,6.6,20.2s-4.4,2.3-6.2,1.1c-4.5-3-2.7-2.6-6.5-5.9s-4.7-1.9-6.7,0-3.5,5.9-4.1,9.4c-1.5,9.7-1.6,15,1.9,24.1s1.6,3,2.5,3.5c3.8,2,7.1-1,10-4.5s5.5-5.2,6.5-4.2c3.1,3.4-10.8,31.5-20.6,26.8-3.8-1.8-6.5-5.4-8-9.5-4.8-13-5.9-22.2-5.7-36.1s.9-15.2,4.4-22.3,7.5-9.6,12.2-13.6c6.9-5.7,5.5-16,1.8-24s-6-12.3-9.7-18.2-7.2-9.5-12.8-12.4-2.5-.4-3.2.6c-4.5,5.5,1.7,14.8,3.7,19.4l2.9,6.7c.5,1.3.2,3.9-1.4,4-4.5.1-13.6-14.4-16.1-21l-3.1-7.9-3.2-9.4c-6.2-19.4-13.1-38.3-21.3-57-2.7-6.3-8.2-19.7-5.7-23.1s8.9-1.3,13.8.5,9.1,4.1,13.5,7.1c30.1,20.8,52.1,56.4,56.1,92.9l.5,11,.3,8.1c.2,4.8,1.5,10.4,5.6,13.5s4.3-1.1,5.3-2.8c9.9-17.1,20.8-33.4,34.4-47.8l5.7-9,12.2-11.7c26.4-23.4,58.1-41.4,92.9-48.9,18.6-4,37.4-5.2,56.4-4.3l13.4.7,6.5.9Z'; @endphp
            <svg class="logo-fly" viewBox="128.36 272.39 336.74 298.65" xmlns="http://www.w3.org/2000/svg" fill="currentColor" style="overflow: visible;">
                <path class="logo-fly__wing logo-fly__wing--left" d="{{ $flyPath }}" style="clip-path: inset(0 50% 0 0);" />
                <path class="logo-fly__wing logo-fly__wing--right" d="{{ $flyPath }}" style="clip-path: inset(0 0 0 50%);" />
            </svg>
        </a>
        <div class="min-w-[90px] flex items-center gap-5 justify-end">
            <button type="button" id="search-toggle" class="text-[11px] font-medium uppercase tracking-[0.18em] hover:opacity-60 transition-opacity" aria-expanded="false" aria-controls="search-drawer">Search</button>
            <a href="{{ auth()->check() ? route('account.show') : route('login') }}" class="hidden sm:inline text-[11px] font-medium uppercase tracking-[0.18em] hover:opacity-60 transition-opacity">Account</a>
            <a href="{{ route('cart.index') }}" id="cart-toggle" class="text-[11px] font-medium uppercase tracking-[0.18em] hover:opacity-60 transition-opacity" aria-controls="cart-drawer">Bag</a>
        </div>
    </header>

    <div id="menu-drawer" class="sidebar-drawer">
        <div class="sidebar-drawer__overlay" id="menu-overlay"></div>
        <div class="sidebar-drawer__panel">
            <button type="button" id="menu-close" class="sidebar-drawer__close" aria-label="Close menu">
                <svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.3"><line x1="2" y1="2" x2="16" y2="16"></line><line x1="16" y1="2" x2="2" y2="16"></line></svg>
            </button>
            <nav class="mt-16">
                <a href="{{ route('home') }}" class="sidebar-drawer__link">Home</a>
                <a href="{{ route('home') }}#catalog" class="sidebar-drawer__link">Catalog</a>
                <a href="{{ route('pages.contact') }}" class="sidebar-drawer__link">Contact</a>
            </nav>
            <form method="POST" action="{{ route('newsletter.store') }}" class="mt-auto">
                @csrf
                <div class="sidebar-drawer__email-row">
                    <input type="email" name="email" required placeholder="Enter your email" class="sidebar-drawer__email-input">
                    <button type="submit" class="sidebar-drawer__email-btn">Subscribe</button>
                </div>
                <label class="sidebar-drawer__email-consent">
                    <input type="checkbox" required class="mt-0.5">
                    <span>I agree to the privacy policy and consent to receive emails and newsletters from PCMKR KH.</span>
                </label>
            </form>
        </div>
    </div>

    <div id="search-drawer" class="search-drawer">
        <div class="search-drawer__overlay" id="search-overlay"></div>
        <div class="search-drawer__panel">
            <div class="search-drawer__input-wrap">
                <svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="9" cy="9" r="6"></circle><line x1="14" y1="14" x2="18" y2="18"></line></svg>
                <input type="search" id="search-input" class="search-drawer__input" placeholder="Search" autocomplete="off">
                <button type="button" id="search-close" aria-label="Close search">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><line x1="2" y1="2" x2="14" y2="14"></line><line x1="14" y1="2" x2="2" y2="14"></line></svg>
                </button>
            </div>
            <div id="search-results" class="mt-4"></div>
        </div>
    </div>

    <div id="cart-drawer" class="cart-drawer">
        <div class="cart-drawer__overlay" id="cart-overlay"></div>
        <aside class="cart-drawer__panel">
            <header class="cart-drawer__head">
                <h2>Your cart <span id="cart-drawer-count">(0)</span></h2>
                <button type="button" id="cart-close" class="cart-drawer__close" aria-label="Close cart">
                    <svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.3"><line x1="2" y1="2" x2="16" y2="16"></line><line x1="16" y1="2" x2="2" y2="16"></line></svg>
                </button>
            </header>
            <div class="cart-drawer__reserve" id="cart-drawer-reserve" style="display: none;">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="13" r="8"></circle><path d="M12 9v4l3 2"></path><path d="M9 2h6"></path></svg>
                Your cart is reserved for <span id="cart-drawer-timer">10:00</span>
            </div>
            <div class="cart-drawer__body" id="cart-drawer-body"></div>
            <footer class="cart-drawer__foot" id="cart-drawer-foot"></footer>
        </aside>
    </div>

    @if (session('status'))
        <div class="bg-[#f4f4f4] text-[11px] uppercase tracking-[0.1em] text-center py-2 relative z-30" style="margin-top: 64px;">
            {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="bg-red-50 text-red-700 text-[11px] uppercase tracking-[0.1em] text-center py-2 relative z-30" style="margin-top: 64px;">
            {{ session('error') }}
        </div>
    @endif

    <main class="flex-1">
        @yield('content')
    </main>

    <footer class="border-t border-[#e5e5e5] mt-auto">
        <div class="max-w-[1440px] mx-auto px-5 py-4 flex flex-col md:flex-row items-center justify-between gap-3.5">
            <nav class="flex flex-wrap items-center justify-center gap-x-[22px] gap-y-2 text-[11px] uppercase tracking-[0.14em]">
                <a href="{{ route('pages.shipping') }}" class="hover:opacity-60">Shipping</a>
                <a href="{{ route('pages.contact') }}" class="hover:opacity-60">Contact</a>
                <a href="https://www.instagram.com/pcmkr.art" target="_blank" rel="noreferrer" class="hover:opacity-60">Instagram</a>
                <a href="{{ route('pages.terms') }}" class="hover:opacity-60">Terms</a>
            </nav>
            <p class="text-[9px] tracking-[0.1em] text-[#8c8c8c] whitespace-nowrap">&copy; {{ date('Y') }}, PCMKR KH</p>
            <form method="POST" action="{{ route('newsletter.store') }}" class="flex items-center border border-[#e5e5e5] rounded-lg overflow-hidden" style="width: 280px; max-width: 86vw;">
                @csrf
                <input type="email" name="email" required placeholder="Email" class="flex-1 min-w-0 px-3 py-2 text-[11px] outline-none">
                <button type="submit" class="shrink-0 text-[10px] uppercase tracking-[0.14em] px-3 py-2 hover:opacity-60">Submit</button>
            </form>
        </div>
    </footer>

    @if ($isHome)
    <script>
        (function () {
            var header = document.getElementById('site-header');
            function onScroll() {
                if (window.scrollY > 24) {
                    header.classList.remove('is-transparent');
                    header.classList.add('is-solid');
                } else {
                    header.classList.add('is-transparent');
                    header.classList.remove('is-solid');
                }
            }
            window.addEventListener('scroll', onScroll, { passive: true });
            onScroll();
        })();
    </script>
    @endif

    <script>
        (function () {
            var toggle = document.getElementById('menu-toggle');
            var drawer = document.getElementById('menu-drawer');
            var close = document.getElementById('menu-close');
            var overlay = document.getElementById('menu-overlay');
            function open() {
                drawer.classList.add('is-open');
                toggle.setAttribute('aria-expanded', 'true');
            }
            function hide() {
                drawer.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
            }
            toggle.addEventListener('click', open);
            close.addEventListener('click', hide);
            overlay.addEventListener('click', hide);
        })();
    </script>

    <script>
        (function () {
            var toggle = document.getElementById('search-toggle');
            var drawer = document.getElementById('search-drawer');
            var close = document.getElementById('search-close');
            var overlay = document.getElementById('search-overlay');
            var input = document.getElementById('search-input');
            var results = document.getElementById('search-results');
            var debounceTimer;

            function open() {
                drawer.classList.add('is-open');
                toggle.setAttribute('aria-expanded', 'true');
                setTimeout(function () { input.focus(); }, 50);
            }
            function hide() {
                drawer.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
            }
            function render(products) {
                if (!products.length) {
                    results.innerHTML = input.value.trim()
                        ? '<p class="text-[12px] text-[#8c8c8c] py-4">No results for &ldquo;' + input.value.replace(/</g, '') + '&rdquo;</p>'
                        : '';
                    return;
                }
                results.innerHTML = products.map(function (p) {
                    return '<a href="' + p.url + '" class="search-drawer__result-item">' +
                        (p.image ? '<img src="' + p.image + '" class="search-drawer__result-img">' : '<div class="search-drawer__result-img"></div>') +
                        '<span class="search-drawer__result-title">' + p.title + '</span>' +
                        '<span class="search-drawer__result-price">$' + p.price + '</span>' +
                        '</a>';
                }).join('');
            }

            toggle.addEventListener('click', open);
            close.addEventListener('click', hide);
            overlay.addEventListener('click', hide);

            input.addEventListener('input', function () {
                clearTimeout(debounceTimer);
                var q = input.value.trim();
                if (!q) { results.innerHTML = ''; return; }
                debounceTimer = setTimeout(function () {
                    fetch('{{ route('search.suggest') }}?q=' + encodeURIComponent(q))
                        .then(function (r) { return r.json(); })
                        .then(function (data) { render(data.products || []); })
                        .catch(function () { results.innerHTML = ''; });
                }, 200);
            });
        })();
    </script>

    <script>
        (function () {
            var toggle = document.getElementById('cart-toggle');
            var drawer = document.getElementById('cart-drawer');
            var close = document.getElementById('cart-close');
            var overlay = document.getElementById('cart-overlay');
            var countEl = document.getElementById('cart-drawer-count');
            var bodyEl = document.getElementById('cart-drawer-body');
            var footEl = document.getElementById('cart-drawer-foot');
            var reserveEl = document.getElementById('cart-drawer-reserve');
            var timerEl = document.getElementById('cart-drawer-timer');
            var csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            var reserveInterval = null;

            function startReserveTimer() {
                clearInterval(reserveInterval);
                var seconds = 10 * 60;
                reserveEl.style.display = 'flex';
                function tick() {
                    var m = Math.floor(seconds / 60);
                    var s = seconds % 60;
                    timerEl.textContent = m + ':' + (s < 10 ? '0' : '') + s;
                    if (seconds <= 0) { clearInterval(reserveInterval); return; }
                    seconds--;
                }
                tick();
                reserveInterval = setInterval(tick, 1000);
            }

            function renderDrawer(data) {
                bodyEl.innerHTML = data.items_html;
                footEl.innerHTML = data.foot_html;
                countEl.textContent = '(' + data.count + ')';
                if (data.count > 0) {
                    startReserveTimer();
                } else {
                    clearInterval(reserveInterval);
                    reserveEl.style.display = 'none';
                }
            }

            function request(url, options) {
                options = options || {};
                var headers = Object.assign({
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                }, options.headers || {});
                return fetch(url, Object.assign({}, options, { headers: headers }))
                    .then(function (r) { return r.json(); })
                    .then(renderDrawer);
            }

            function openDrawer() {
                drawer.classList.add('is-open');
                request('{{ route('cart.drawer') }}');
            }
            function hideDrawer() {
                drawer.classList.remove('is-open');
            }

            if (toggle) {
                toggle.addEventListener('click', function (e) {
                    e.preventDefault();
                    openDrawer();
                });
            }
            close.addEventListener('click', hideDrawer);
            overlay.addEventListener('click', hideDrawer);

            bodyEl.addEventListener('click', function (e) {
                var qtyBtn = e.target.closest('.cd__qty-btn');
                if (qtyBtn) {
                    var key = qtyBtn.closest('[data-cd-key]').getAttribute('data-cd-key');
                    var qty = qtyBtn.getAttribute('data-cd-qty');
                    request('/cart/' + encodeURIComponent(key), {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ quantity: qty }),
                    });
                    return;
                }
                var removeBtn = e.target.closest('.cd__remove');
                if (removeBtn) {
                    var removeKey = removeBtn.getAttribute('data-cd-key');
                    request('/cart/' + encodeURIComponent(removeKey), { method: 'DELETE' });
                }
            });

            document.addEventListener('submit', function (e) {
                if (e.target.id !== 'pdp-form') return;
                e.preventDefault();
                var form = e.target;
                drawer.classList.add('is-open');
                request(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                });
            });
        })();
    </script>
</body>
</html>
