@extends('layouts.inbox', ['part' => 'chosen'])

@section('readings')
    <h1 class="nascosto">{{ __('inbox.chosen') }}</h1>
    @if ($isLidarrFailing)
        <p class="avviso" role="alert">
            <b>{{ $lidarrFailing }}</b>
            @if ($hasStatuses)
                {{ __('inbox.statuses_old') }}
            @endif
            {{ __('inbox.choices_wait') }}
        </p>
    @endif
    @if (! $isLidarrFailing || ! $hasStatuses)
        <p class="nota">{{ $statusesRead }}</p>
    @endif
@endsection

@section('albums')
    @if ($albums->isEmpty())
        <div class="vuoto">
            <h2 class="titolo">{{ __('inbox.chosen_empty') }}</h2>
            <p>{{ __('inbox.chosen_empty_help') }}</p>
        </div>
    @else
        <ul class="scelti">
            @foreach ($albums as $album)
                @include('parts.chosen_row')
            @endforeach
        </ul>
    @endif
@endsection
