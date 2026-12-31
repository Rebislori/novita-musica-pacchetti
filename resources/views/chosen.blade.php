@extends('layouts.inbox', ['part' => 'chosen'])

@section('readings')
    <h1 class="nascosto">{{ __('inbox.chosen') }}</h1>
    @foreach ($problems as $problem)
        <p class="avviso" role="alert"><b>{{ $problem->problem }}</b> @include('parts.dated_text', ['text' => $problem->help])</p>
    @endforeach
    @if ($isReadingShown)
        <p class="nota">{{ $statusesRead }}</p>
    @endif
@endsection

@section('albums')
    @if (! $hasChosen)
        <div class="vuoto">
            <h2 class="titolo">{{ __('inbox.chosen_empty') }}</h2>
            <p>{{ __('inbox.chosen_empty_help') }}</p>
        </div>
    @elseif ($albums->isNotEmpty())
        <ul class="scelti">
            @foreach ($albums as $album)
                @include('parts.chosen_row')
            @endforeach
        </ul>
    @endif
@endsection
