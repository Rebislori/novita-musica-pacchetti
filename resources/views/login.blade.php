@extends('layouts.page')

@section('content')
    <h1>{{ __('home.title') }}</h1>
    @if ($passwordMissing)
        <p>{{ __('access.missing') }}</p>
    @endif
    <form method="post" action="{{ route('login') }}">
        @csrf
        <p>
            <label for="password">{{ __('access.password') }}</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required autofocus>
        </p>
        @error('password')
            <p role="alert">{{ $message }}</p>
        @enderror
        <p><button type="submit">{{ __('access.enter') }}</button></p>
    </form>
@endsection
