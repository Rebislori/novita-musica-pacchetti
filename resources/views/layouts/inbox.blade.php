{{-- Ciò che le due parti della lista hanno in comune: voci, avvisi, versione e i gesti di public/js/inbox.js. --}}
@extends('layouts.page')

@section('head')
    <script src="{{ asset('js/inbox.js') }}" defer></script>
@endsection

@section('content')
    <nav class="voci" aria-label="{{ __('inbox.parts') }}">
        <a href="{{ route('home') }}" @if ($part === 'to_choose') aria-current="page" @endif>{{ __('inbox.to_choose') }}</a>
        <a href="{{ route('chosen') }}" @if ($part === 'chosen') aria-current="page" @endif>{{ __('inbox.chosen') }}</a>
    </nav>
    <div class="corpo">
        @if ($announcement !== null)
            <p class="avviso quieto"><b>{{ $announcement->title }}</b>
                @foreach ($announcement->lines as $line)
                    @include('parts.dated_text', ['text' => $line])<br>
                @endforeach
                {{ $announcement->help }}</p>
        @endif
        @foreach ($notices as $notice)
            <p class="avviso" role="alert">{{ $notice }}</p>
        @endforeach
        @yield('readings')
    </div>
    @yield('albums')
    <div class="corpo">
        <p class="nota">@if ($hasFakeData) {{ __('home.fake_data') }} @endif {{ $version }}</p>
    </div>
    {{-- Compare sull'album toccato quando un gesto non riesce. --}}
    <template id="failed">
        <p class="avviso" role="alert" data-failed><b>{{ __('inbox.failed') }}</b> {{ __('inbox.failed_help') }}</p>
    </template>
@endsection
