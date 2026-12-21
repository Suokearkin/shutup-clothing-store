@extends('admin.layout')

@section('title', 'Add product — SHUT.UP Admin')

@section('content')
<h1 class="text-[20px] font-normal mb-6">Add product</h1>

<form method="POST" action="{{ route('admin.products.store') }}" enctype="multipart/form-data">
    @csrf
    @include('admin.products.form')
</form>
@endsection
