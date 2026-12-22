@extends('admin.layout')

@section('title', 'Order #'.$order->id.' — SHUT.UP Admin')

@section('content')
<a href="{{ route('admin.orders.index') }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60">&larr; All orders</a>

<h1 class="text-[20px] font-normal mt-4 mb-6">Order #{{ $order->id }}</h1>

<div class="grid grid-cols-2 gap-8 max-w-[800px] mb-8">
    <div>
        <h2 class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-2">Customer</h2>
        <p class="text-[13px]">{{ $order->customer_name }}</p>
        <p class="text-[13px] text-[#8c8c8c]">{{ $order->customer_email }}</p>
    </div>
    <div>
        <h2 class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-2">Shipping address</h2>
        <p class="text-[13px]">{{ $order->address }}</p>
    </div>
</div>

<h2 class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-2">Items</h2>
<table class="w-full text-[13px] max-w-[800px] mb-8">
    <thead>
        <tr class="text-left text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] border-b border-[#eee]">
            <th class="py-2 pr-4">Product</th>
            <th class="py-2 pr-4">Size</th>
            <th class="py-2 pr-4">Qty</th>
            <th class="py-2 pr-4">Price</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($order->items as $item)
            <tr class="border-b border-[#eee]">
                <td class="py-3 pr-4">{{ $item->title }}</td>
                <td class="py-3 pr-4">{{ $item->size ?? '—' }}</td>
                <td class="py-3 pr-4">{{ $item->quantity }}</td>
                <td class="py-3 pr-4">${{ number_format($item->price, 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<p class="text-[13px] mb-8">Total: <strong>${{ number_format($order->total, 2) }}</strong></p>

<h2 class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-2">Status</h2>
<form method="POST" action="{{ route('admin.orders.updateStatus', $order) }}" class="flex items-center gap-3">
    @csrf
    @method('PATCH')
    <select name="status" class="border border-[#ddd] px-3 py-2 text-[13px] uppercase tracking-[0.05em]">
        @foreach (array_merge([$order->status], \App\Models\Order::TRANSITIONS[$order->status] ?? []) as $status)
            <option value="{{ $status }}" {{ $order->status === $status ? 'selected' : '' }}>{{ (new \App\Models\Order(['status' => $status]))->statusLabel() }}</option>
        @endforeach
    </select>
    <button type="submit" class="bg-[#111] text-white text-[11px] uppercase tracking-[0.1em] px-4 py-2 hover:opacity-80 transition-opacity">
        Update status
    </button>
</form>
@endsection
