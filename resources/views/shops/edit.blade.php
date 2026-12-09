@extends('layouts.app')

@section('title', 'Edit '.$shop->name)

@section('body_class', 'form-page')

@section('content')
    <div class="page-head">
        <div>
            <h1>Edit {{ $shop->name }}</h1>
            <p>Drag the pin to move the shop.</p>
        </div>
    </div>

    @include('shops.form', [
        'action' => route('shops.update', $shop),
        'method' => 'PUT',
        'submit' => 'Save changes',
    ])
@endsection
