@extends('layouts.app')

@section('title', 'Terms — SHUT.UP')

@section('content')
<div class="max-w-[860px] mx-auto px-5 pt-20 pb-20">
    <h1 class="text-[28px] font-medium tracking-[-0.01em] mb-8">Terms</h1>
    <div class="text-[12px] leading-[2] text-[#333] space-y-6">
        <p>These Terms of Service govern your use of this website and any purchase you make from SHUT.UP ("SHUT.UP", "we", "us"). By accessing the site or placing an order, you agree to these terms.</p>

        <div>
            <h2 class="text-[12px] font-medium uppercase tracking-[0.1em] mb-2">1. Products</h2>
            <p>Our garments are produced in small runs. Variation in wash, fade, distressing and minor differences in measurement are characteristic of how these pieces are made and are not defects.</p>
        </div>
        <div>
            <h2 class="text-[12px] font-medium uppercase tracking-[0.1em] mb-2">2. Orders and payment</h2>
            @if ($payByCard)
                <p id="terms-payment">Orders are paid by card on Stripe's secure payment page. We never see or store your card details. An order is confirmed once Stripe tells us the payment went through; until then the items are held for you for about half an hour, and an order that isn't paid in that time is cancelled automatically and nothing is charged.</p>
            @else
                <p id="terms-payment">This is a demonstration storefront built for a class project. No real payments are processed and no orders are fulfilled.</p>
            @endif
        </div>
        <div>
            <h2 class="text-[12px] font-medium uppercase tracking-[0.1em] mb-2">3. Intellectual property</h2>
            <p>All content on this site, including designs, graphics, artwork, photography, text and the SHUT.UP name and logos, belongs to SHUT.UP or is used with permission.</p>
        </div>
        <div>
            <h2 class="text-[12px] font-medium uppercase tracking-[0.1em] mb-2">4. Contact</h2>
            <p>
                SHUT.UP<br>
                Cambokicks, St 310, Phnom Penh, Cambodia<br>
                Email: local@shutup.art<br>
                Phone: +855 99 564 942
            </p>
        </div>
    </div>
</div>
@endsection
