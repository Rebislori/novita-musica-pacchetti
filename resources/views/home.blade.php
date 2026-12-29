@extends('layouts.page')

@section('content')
    <h1>{{ __('home.title') }}</h1>
    @foreach ($notices as $notice)
        <p role="alert">{{ $notice }}</p>
    @endforeach
    @if ($hasFakeData)
        <p>{{ __('home.fake_data') }}</p>
    @endif
    <p>{{ __('home.running') }}</p>
    <p>{{ __('home.now', ['now' => $now]) }}</p>
    <p>{{ $version }}</p>
@endsection
