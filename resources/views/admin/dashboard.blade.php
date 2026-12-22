@extends('admin.layout')

@section('title', 'Dashboard — SHUT.UP Admin')

@section('content')
<h1 class="text-[20px] font-normal mb-6">Dashboard</h1>

<div class="grid grid-cols-2 md:grid-cols-3 gap-px bg-[#eee] mb-10">
    <div class="bg-white p-5">
        <p class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Total orders</p>
        <p class="text-[28px] font-normal">{{ $totalOrders }}</p>
    </div>
    <div class="bg-white p-5">
        <p class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Total revenue</p>
        <p class="text-[28px] font-normal">${{ number_format($totalRevenue, 2) }}</p>
    </div>
    <div class="bg-white p-5">
        <p class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Total products</p>
        <p class="text-[28px] font-normal">{{ $totalProducts }}</p>
    </div>
    <div class="bg-white p-5">
        <p class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Sold out</p>
        <p class="text-[28px] font-normal">{{ $soldOutProducts }}</p>
    </div>
    <div class="bg-white p-5">
        <p class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Subscribers</p>
        <p class="text-[28px] font-normal">{{ $totalSubscribers }}</p>
    </div>
    <div class="bg-white p-5">
        <p class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Unread messages</p>
        <p class="text-[28px] font-normal">{{ $unreadMessages }}</p>
    </div>
</div>

<h2 class="text-[13px] font-medium uppercase tracking-[0.1em] mb-3">Recent orders</h2>
<table class="w-full text-[13px] max-w-[800px]">
    <thead>
        <tr class="text-left text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] border-b border-[#eee]">
            <th class="py-2 pr-4">Order #</th>
            <th class="py-2 pr-4">Customer</th>
            <th class="py-2 pr-4">Total</th>
            <th class="py-2 pr-4">Status</th>
            <th class="py-2 pr-4">Date</th>
            <th class="py-2 pr-4"></th>
        </tr>
    </thead>
    <tbody>
        @forelse ($recentOrders as $order)
            <tr class="border-b border-[#eee]">
                <td class="py-3 pr-4">#{{ $order->id }}</td>
                <td class="py-3 pr-4">{{ $order->customer_name }}</td>
                <td class="py-3 pr-4">${{ number_format($order->total, 2) }}</td>
                <td class="py-3 pr-4 uppercase text-[11px] tracking-[0.1em]">{{ $order->statusLabel() }}</td>
                <td class="py-3 pr-4">{{ $order->created_at->format('M j, Y') }}</td>
                <td class="py-3 pr-4 text-right">
                    <a href="{{ route('admin.orders.show', $order) }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60">View</a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="py-6 text-[#8c8c8c]">No orders yet.</td>
            </tr>
        @endforelse
    </tbody>
</table>
@endsection
