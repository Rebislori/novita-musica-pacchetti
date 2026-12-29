@extends('layouts.page')

@section('content')
    <div class="corpo">
        @foreach ($notices as $notice)
            <p class="avviso" role="alert">{{ $notice }}</p>
        @endforeach
        @if ($hasFakeData)
            <p class="avviso quieto">{{ __('home.fake_data') }}</p>
        @endif
        <h1 class="titolo">{{ __('home.running') }}</h1>
        <p>{{ __('home.now', ['now' => $now]) }}</p>
        <p class="nota">{{ $version }}</p>
    </div>
@endsection
