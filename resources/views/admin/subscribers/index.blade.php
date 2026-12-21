@extends('admin.layout')

@section('title', 'Subscribers — SHUT.UP Admin')

@section('content')
<h1 class="text-[20px] font-normal mb-6">Subscribers</h1>

<table class="w-full text-[13px]">
    <thead>
        <tr class="text-left text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] border-b border-[#eee]">
            <th class="py-2 pr-4">Email</th>
            <th class="py-2 pr-4">Source</th>
            <th class="py-2 pr-4">Signed up</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($subscribers as $subscriber)
            <tr class="border-b border-[#eee]">
                <td class="py-3 pr-4">{{ $subscriber->email }}</td>
                <td class="py-3 pr-4">{{ $subscriber->source }}</td>
                <td class="py-3 pr-4">{{ $subscriber->created_at->format('M j, Y') }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="3" class="py-6 text-[#8c8c8c]">No subscribers yet.</td>
            </tr>
        @endforelse
    </tbody>
</table>

<div class="mt-6">
    {{ $subscribers->links() }}
</div>
@endsection
