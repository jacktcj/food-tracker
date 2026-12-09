@php
    $code = $exception->getStatusCode();
    [$title, $message] = match ($code) {
        503 => ['Back soon', 'Food Nearby is down for a moment. Please try again in a few minutes.'],
        default => ['Something went wrong', 'Something broke on our side. Please try again in a moment. If it keeps happening, the database may be unreachable.'],
    };
@endphp

@include('errors.layout')
