@extends('admin.layout')

@section('title', 'Orders — SHUT.UP Admin')

@section('content')
<h1 class="text-[20px] font-normal mb-6">Orders</h1>

@include('admin._filters', [
    'action' => route('admin.orders.index'),
    'placeholder' => 'Order #, name or email',
    'q' => $q,
    'filterName' => 'status',
    'filterValue' => $status,
    'filterLabel' => 'Status',
    'filterOptions' => collect(\App\Models\Order::STATUSES)->mapWithKeys(fn ($s) => [$s => (new \App\Models\Order(['status' => $s]))->statusLabel()])->all(),
])

<table class="w-full text-[13px]">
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
        @forelse ($orders as $order)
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
                <td colspan="6" class="py-6 text-[#8c8c8c]">{{ ($q !== '' || $status) ? 'No orders match your filters.' : 'No orders yet.' }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

<div class="mt-6">
    {{ $orders->links() }}
</div>
@endsection
