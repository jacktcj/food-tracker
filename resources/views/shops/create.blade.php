@extends('layouts.app')

@section('title', 'Add a food shop')

@section('content')
    <div class="page-head">
        <div>
            <h1>Add a food shop</h1>
            <p>Fill in the details, then pin the shop on the map.</p>
        </div>
    </div>

    @include('shops.form', [
        'action' => route('shops.store'),
        'submit' => 'Save shop',
    ])
@endsection
