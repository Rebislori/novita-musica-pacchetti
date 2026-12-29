@extends('layouts.inbox', ['part' => 'to_choose'])

@section('readings')
    <h1 class="nascosto">{{ __('inbox.to_choose') }}</h1>
    <p class="nota">{{ $sitesRead }}</p>
    @if ($failingSites->isNotEmpty())
        <p class="avviso" role="alert">
            @foreach ($failingSites as $failing)
                <b>{{ $failing }}</b>
            @endforeach
            @if ($hasFineSites)
                {{ __('inbox.other_sites_fine') }}
            @endif
            {{ __('inbox.sites_retry') }}
        </p>
    @endif
@endsection

@section('albums')
    @forelse ($albums as $album)
        @include('parts.to_choose_card')
    @empty
        <div class="vuoto">
            <h2 class="titolo">{{ __('inbox.to_choose_empty') }}</h2>
            <p>{{ __('inbox.to_choose_empty_help') }}</p>
        </div>
    @endforelse
@endsection
