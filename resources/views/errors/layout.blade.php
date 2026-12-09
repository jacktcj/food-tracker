{{-- Shared by the 4xx and 5xx error pages. Expects $title and $message. --}}
@extends('layouts.guest')

@section('title', $title)

@section('content')
    <p class="error-code">{{ $code }}</p>
    <h1>{{ $title }}</h1>
    <p class="error-message">{{ $message }}</p>
    <a class="btn btn-block" href="{{ url('/') }}">Back to Food Nearby</a>
@endsection
