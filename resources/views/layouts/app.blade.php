<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SHUT.UP')</title>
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
        .logo-fly { height: 38px; width: auto; display: inline-block; }
        .logo-fly:hover { opacity: 0.75; transform: scale(1.03); }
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
        .cart-drawer__head h2 span { color: #E8336D; font-weight: 400; }
        .cart-drawer__close { color: #111; }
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
        .cd__bar span { display: block; height: 100%; background: #E8336D; transition: width .3s ease; }
        .cart-drawer__foot { border-top: 1px solid #eee; padding: 16px 20px 20px; }
        .cd__foot-row { display: flex; align-items: center; justify-content: space-between; font-size: 13px; text-transform: uppercase; letter-spacing: .06em; margin-bottom: 6px; }
        .cd__foot-note { font-size: 11px; color: #8c8c8c; margin-bottom: 12px; }
        .cd__checkout { display: block; text-align: center; background: #111; color: #fff; padding: 14px; font-size: 11px; text-transform: uppercase; letter-spacing: .1em; border-radius: 999px; }
        .cd__checkout:hover { opacity: .85; }
    </style>
    @stack('head')
</head>
<body class="bg-white text-[#111] min-h-screen flex flex-col">

    @php $isHome = request()->routeIs('home'); @endphp

    <header class="site-header {{ $isHome ? 'is-transparent' : 'is-solid' }}" id="site-header">
        <div class="min-w-[90px] flex items-center relative">
            <button type="button" id="menu-toggle" class="text-[11px] font-medium uppercase tracking-[0.18em] hover:opacity-60 transition-opacity" aria-expanded="false" aria-haspopup="dialog" aria-controls="menu-drawer">Menu</button>
        </div>
        <a href="{{ route('home') }}" class="absolute left-1/2 -translate-x-1/2" aria-label="SHUT.UP — home">
            <img src="{{ asset('images/shutup-logo.png') }}" alt="" class="logo-fly" style="height: 38px; width: 99px; object-fit: contain; transition: opacity 0.2s ease, transform 0.2s ease;">
        </a>
        <div class="min-w-[90px] flex items-center gap-5 justify-end">
            <button type="button" id="search-toggle" class="text-[11px] font-medium uppercase tracking-[0.18em] hover:opacity-60 transition-opacity" aria-expanded="false" aria-haspopup="dialog" aria-controls="search-drawer">Search</button>
            <a href="{{ auth()->check() ? route('account.show') : route('login') }}" class="hidden sm:inline text-[11px] font-medium uppercase tracking-[0.18em] hover:opacity-60 transition-opacity">Account</a>
            <a href="{{ route('cart.index') }}" id="cart-toggle" class="text-[11px] font-medium uppercase tracking-[0.18em] hover:opacity-60 transition-opacity" aria-expanded="false" aria-haspopup="dialog" aria-controls="cart-drawer">Bag</a>
        </div>
    </header>

    <div id="menu-drawer" class="sidebar-drawer">
        <div class="sidebar-drawer__overlay" id="menu-overlay"></div>
        <div class="sidebar-drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
            <button type="button" id="menu-close" class="sidebar-drawer__close" aria-label="Close menu">
                <svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.3"><line x1="2" y1="2" x2="16" y2="16"></line><line x1="16" y1="2" x2="2" y2="16"></line></svg>
            </button>
            <nav class="mt-16">
                <a href="{{ route('home') }}" class="sidebar-drawer__link">Home</a>
                <a href="{{ route('shop') }}" class="sidebar-drawer__link">Catalog</a>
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
                    <span>I agree to the privacy policy and consent to receive emails and newsletters from SHUT.UP.</span>
                </label>
            </form>
        </div>
    </div>

    <div id="search-drawer" class="search-drawer">
        <div class="search-drawer__overlay" id="search-overlay"></div>
        <div class="search-drawer__panel" role="dialog" aria-modal="true" aria-label="Search">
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
        <aside class="cart-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="cart-drawer-title">
            <header class="cart-drawer__head">
                <h2 id="cart-drawer-title">Your cart <span id="cart-drawer-count">(0)</span></h2>
                <button type="button" id="cart-close" class="cart-drawer__close" aria-label="Close cart">
                    <svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.3"><line x1="2" y1="2" x2="16" y2="16"></line><line x1="16" y1="2" x2="2" y2="16"></line></svg>
                </button>
            </header>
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
                <a href="https://www.instagram.com/shut.up_xyz" target="_blank" rel="noreferrer" class="hover:opacity-60">Instagram</a>
                <a href="{{ route('pages.terms') }}" class="hover:opacity-60">Terms</a>
            </nav>
            <p class="text-[9px] tracking-[0.1em] text-[#8c8c8c] whitespace-nowrap">&copy; {{ date('Y') }}, SHUT.UP</p>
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
        // Shared dialog behaviour for the menu, search and cart drawers: Escape
        // closes, Tab stays inside, the page behind is inert, and focus returns
        // to whatever opened the drawer. It reacts to the drawers' `is-open`
        // class, so each drawer's own open/close code stays as it is.
        (function () {
            var drawers = [
                { id: 'menu-drawer', close: 'menu-close', toggle: 'menu-toggle', focus: 'menu-close' },
                { id: 'search-drawer', close: 'search-close', toggle: 'search-toggle', focus: 'search-input' },
                { id: 'cart-drawer', close: 'cart-close', toggle: 'cart-toggle', focus: 'cart-close' }
            ].map(function (d) {
                return {
                    el: document.getElementById(d.id),
                    closeBtn: document.getElementById(d.close),
                    toggleEl: document.getElementById(d.toggle),
                    focusEl: document.getElementById(d.focus),
                    wasOpen: false,
                    returnTo: null
                };
            }).filter(function (d) { return d.el; });

            var FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

            function isOpen(d) { return d.el.classList.contains('is-open'); }
            function openDrawer() {
                for (var i = drawers.length - 1; i >= 0; i--) { if (isOpen(drawers[i])) { return drawers[i]; } }
                return null;
            }
            function setBackgroundInert(inert) {
                document.querySelectorAll('header.site-header, main, body > footer').forEach(function (node) {
                    if (inert) { node.setAttribute('inert', ''); } else { node.removeAttribute('inert'); }
                });
            }
            function focusables(d) {
                var panel = d.el.querySelector('[role="dialog"]') || d.el;
                return Array.prototype.filter.call(panel.querySelectorAll(FOCUSABLE), function (node) {
                    return node.getClientRects().length > 0;
                });
            }

            function sync() {
                drawers.forEach(function (d) {
                    var now = isOpen(d);
                    if (now === d.wasOpen) { return; }
                    d.wasOpen = now;
                    if (now) {
                        var active = document.activeElement;
                        d.returnTo = (active && active !== document.body) ? active : d.toggleEl;
                        setBackgroundInert(true);
                        (d.focusEl || focusables(d)[0] || d.closeBtn).focus();
                    } else {
                        if (!openDrawer()) { setBackgroundInert(false); }
                        var target = (d.returnTo && document.contains(d.returnTo)) ? d.returnTo : d.toggleEl;
                        if (target) { target.focus(); }
                        d.returnTo = null;
                    }
                });
            }

            var observer = new MutationObserver(sync);
            drawers.forEach(function (d) {
                observer.observe(d.el, { attributes: true, attributeFilter: ['class'] });
            });

            document.addEventListener('keydown', function (e) {
                var d = openDrawer();
                if (!d) { return; }

                if (e.key === 'Escape') {
                    e.preventDefault();
                    d.closeBtn.click();
                    return;
                }

                if (e.key !== 'Tab') { return; }
                var items = focusables(d);
                if (!items.length) { e.preventDefault(); return; }
                var first = items[0];
                var last = items[items.length - 1];
                var inside = items.indexOf(document.activeElement) !== -1;
                if (e.shiftKey && (document.activeElement === first || !inside)) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && (document.activeElement === last || !inside)) {
                    e.preventDefault();
                    first.focus();
                }
            });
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
            var searchController = null;

            function open() {
                drawer.classList.add('is-open');
                toggle.setAttribute('aria-expanded', 'true');
                setTimeout(function () { input.focus(); }, 50);
            }
            function hide() {
                drawer.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
            }
            function el(tag, className, text) {
                var node = document.createElement(tag);
                if (className) { node.className = className; }
                if (text !== undefined) { node.textContent = text; }
                return node;
            }
            function safeUrl(u) {
                try {
                    var parsed = new URL(u, window.location.origin);
                    return (parsed.protocol === 'http:' || parsed.protocol === 'https:') ? parsed.href : '';
                } catch (e) { return ''; }
            }
            function render(products) {
                results.textContent = '';
                if (!products.length) {
                    if (input.value.trim()) {
                        results.appendChild(el('p', 'text-[12px] text-[#8c8c8c] py-4', 'No results for \u201c' + input.value.trim() + '\u201d'));
                    }
                    return;
                }
                products.forEach(function (p) {
                    var a = el('a', 'search-drawer__result-item');
                    a.href = safeUrl(p.url) || '#';
                    var imgSrc = p.image ? safeUrl(p.image) : '';
                    if (imgSrc) {
                        var img = el('img', 'search-drawer__result-img');
                        img.src = imgSrc;
                        a.appendChild(img);
                    } else {
                        a.appendChild(el('div', 'search-drawer__result-img'));
                    }
                    a.appendChild(el('span', 'search-drawer__result-title', p.title));
                    a.appendChild(el('span', 'search-drawer__result-price', '$' + p.price));
                    results.appendChild(a);
                });
            }

            toggle.addEventListener('click', open);
            close.addEventListener('click', hide);
            overlay.addEventListener('click', hide);

            input.addEventListener('input', function () {
                clearTimeout(debounceTimer);
                // Any in-flight request is now stale; cancel it so it can't overwrite newer results.
                if (searchController) { searchController.abort(); searchController = null; }
                var q = input.value.trim();
                if (!q) { results.textContent = ''; return; }
                debounceTimer = setTimeout(function () {
                    var controller = new AbortController();
                    searchController = controller;
                    fetch('{{ route('search.suggest') }}?q=' + encodeURIComponent(q), { signal: controller.signal })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (searchController !== controller) { return; }
                            render(data.products || []);
                        })
                        .catch(function (err) {
                            if (err && err.name === 'AbortError') { return; }
                            if (searchController === controller) { results.textContent = ''; }
                        });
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
            var csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            var cartBase = '{{ url('/cart') }}/';

            function renderDrawer(data) {
                bodyEl.innerHTML = data.items_html;
                footEl.innerHTML = data.foot_html;
                countEl.textContent = '(' + data.count + ')';
            }

            function showError(message) {
                var old = bodyEl.querySelector('.cd__error');
                if (old) { old.remove(); }
                var p = document.createElement('p');
                p.className = 'cd__error';
                p.setAttribute('role', 'alert');
                p.style.cssText = 'color:#b91c1c;font-size:12px;padding:12px 0;';
                p.textContent = message;
                bodyEl.insertBefore(p, bodyEl.firstChild);
            }

            function request(url, options) {
                options = options || {};
                var headers = Object.assign({
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                }, options.headers || {});
                return fetch(url, Object.assign({}, options, { headers: headers }))
                    .then(function (r) {
                        return r.json().catch(function () { return {}; }).then(function (data) {
                            if (!r.ok || typeof data.items_html !== 'string') {
                                var first = data && data.errors ? Object.values(data.errors)[0] : null;
                                var msg = (first && first[0]) || (r.status === 422 && data.message) || 'Something went wrong. Please try again.';
                                if (r.status === 419) { msg = 'Your session expired. Please refresh the page.'; }
                                throw new Error(msg);
                            }
                            return data;
                        });
                    })
                    .then(renderDrawer)
                    .catch(function (err) { showError(err.message || 'Something went wrong. Please try again.'); });
            }

            function openDrawer() {
                drawer.classList.add('is-open');
                if (toggle) { toggle.setAttribute('aria-expanded', 'true'); }
                request('{{ route('cart.drawer') }}');
            }
            function hideDrawer() {
                drawer.classList.remove('is-open');
                if (toggle) { toggle.setAttribute('aria-expanded', 'false'); }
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
                    request(cartBase + encodeURIComponent(key), {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ quantity: qty }),
                    });
                    return;
                }
                var removeBtn = e.target.closest('.cd__remove');
                if (removeBtn) {
                    var removeKey = removeBtn.getAttribute('data-cd-key');
                    request(cartBase + encodeURIComponent(removeKey), { method: 'DELETE' });
                }
            });

            document.addEventListener('submit', function (e) {
                if (e.target.id !== 'pdp-form') return;
                e.preventDefault();
                var form = e.target;
                drawer.classList.add('is-open');
                if (toggle) { toggle.setAttribute('aria-expanded', 'true'); }
                request(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                });
            });
        })();
    </script>
</body>
</html>
