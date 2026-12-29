@extends('layouts.page')

@section('content')
    <div class="vuoto">
        <h1 class="titolo">{{ $title }}</h1>
        <p>{{ $help }}</p>
    </div>
    <div class="corpo">
        <a class="pulsante" href="{{ route('home') }}">{{ __('errors.home') }}</a>
    </div>
@endsection
