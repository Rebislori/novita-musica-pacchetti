@extends('layouts.page')

@section('content')
    <form class="corpo" method="post" action="{{ route('login') }}">
        @csrf
        <h1 class="nascosto">{{ __('access.enter') }}</h1>
        @if ($passwordMissing)
            <p class="avviso">{{ __('access.missing') }}</p>
        @endif
        <div class="campo">
            <label for="password">{{ __('access.password') }}</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required autofocus @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            @error('password')
                <p class="errore" id="password-error" role="alert">{{ $message }}</p>
            @enderror
        </div>
        <button type="submit" class="pulsante principale">{{ __('access.enter') }}</button>
    </form>
@endsection
