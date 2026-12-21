@extends('admin.layout')

@section('title', 'Edit product — SHUT.UP Admin')

@section('content')
<h1 class="text-[20px] font-normal mb-6">Edit product</h1>

<form method="POST" action="{{ route('admin.products.update', $product) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    @include('admin.products.form')
</form>
@endsection
