@extends('admin.layout')

@section('title', 'Messages — SHUT.UP Admin')

@section('content')
<h1 class="text-[20px] font-normal mb-6">Contact messages</h1>

@include('admin._filters', [
    'action' => route('admin.contact-messages.index'),
    'placeholder' => 'Name or email',
    'q' => $q,
    'filterName' => 'state',
    'filterValue' => $state,
    'filterLabel' => 'Status',
    'filterOptions' => ['unread' => 'Unread', 'read' => 'Read'],
])

<table class="w-full text-[13px]">
    <thead>
        <tr class="text-left text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] border-b border-[#eee]">
            <th class="py-2 pr-4"></th>
            <th class="py-2 pr-4">Name</th>
            <th class="py-2 pr-4">Email</th>
            <th class="py-2 pr-4">Message</th>
            <th class="py-2 pr-4">Date</th>
            <th class="py-2 pr-4"></th>
        </tr>
    </thead>
    <tbody>
        @forelse ($messages as $message)
            <tr class="border-b border-[#eee] {{ $message->read_at === null ? 'font-medium' : 'text-[#8c8c8c]' }}">
                <td class="py-3 pr-4">
                    @if ($message->read_at === null)
                        <span class="inline-block w-2 h-2 rounded-full bg-[#E8336D]" aria-label="Unread"></span>
                    @endif
                </td>
                <td class="py-3 pr-4">{{ $message->name }}</td>
                <td class="py-3 pr-4">{{ $message->email }}</td>
                <td class="py-3 pr-4 max-w-[320px] truncate">{{ $message->message }}</td>
                <td class="py-3 pr-4">{{ $message->created_at->format('M j, Y') }}</td>
                <td class="py-3 pr-4 text-right">
                    <a href="{{ route('admin.contact-messages.show', $message) }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60">View</a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="py-6 text-[#8c8c8c]">{{ ($q !== '' || $state) ? 'No messages match your filters.' : 'No messages yet.' }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

<div class="mt-6">
    {{ $messages->links() }}
</div>
@endsection
