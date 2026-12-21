@extends('admin.layout')

@section('title', 'Message from '.$message->name.' — SHUT.UP Admin')

@section('content')
<a href="{{ route('admin.contact-messages.index') }}" class="text-[11px] uppercase tracking-[0.1em] hover:opacity-60">&larr; All messages</a>

<h1 class="text-[20px] font-normal mt-4 mb-6">Message from {{ $message->name }}</h1>

<div class="max-w-[600px]">
    <p class="text-[13px] mb-1"><strong>Name:</strong> {{ $message->name }}</p>
    <p class="text-[13px] mb-1"><strong>Email:</strong> {{ $message->email }}</p>
    <p class="text-[13px] mb-6"><strong>Received:</strong> {{ $message->created_at->format('M j, Y g:ia') }}</p>

    <h2 class="text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-2">Message</h2>
    <p class="text-[13px] whitespace-pre-wrap border border-[#eee] p-4">{{ $message->message }}</p>
</div>
@endsection
