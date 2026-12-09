@php
    $code = $exception->getStatusCode();
    [$title, $message] = match ($code) {
        403 => ['Not allowed', 'You don’t have permission to do that. Only the person who added a shop can change or delete it.'],
        404 => ['Page not found', 'This page doesn’t exist. If you followed a link to a shop, it may have been deleted.'],
        419 => ['Page expired', 'Your session expired. Go back, reload the page and try again.'],
        429 => ['Too many requests', 'You’ve tried that too many times. Wait a minute, then try again.'],
        default => ['Something went wrong', 'The request couldn’t be completed. Please try again.'],
    };
@endphp

@include('errors.layout')
