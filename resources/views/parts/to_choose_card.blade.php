<article class="album" data-album>
    @if ($album->isDismissed)
        <div class="scelta-fatta">
            <p role="status">{{ $album->dismissedNote }}</p>
            <form method="post" action="{{ route('albums.undo_dismissal', $album->id) }}">
                @csrf
                <button type="submit" class="pulsante">{{ __('inbox.restore') }}</button>
            </form>
        </div>
    @else
        <div class="chi">
            <h2 class="titolo" id="album-{{ $album->id }}">{{ $album->title }}</h2>
            <p class="artista">{{ $album->artist }}</p>
            <p class="genere">{{ $album->genre }}</p>
        </div>
        @if ($album->score === '')
            <p class="voto assente" aria-hidden="true">?</p>
        @else
            <p @class(['voto', 'lungo' => $album->hasLongScore])><span class="nascosto">{{ __('inbox.score_word') }}</span> {{ $album->score }}</p>
        @endif
        <ul class="siti">
            @foreach ($album->sites as ['name' => $site, 'url' => $url, 'score' => $score])
                <li><a href="{{ $url }}"><span>{{ $site }}</span> <span>{{ $score }}</span></a></li>
            @endforeach
        </ul>
        @if ($album->isChosen)
            <div class="scelta-fatta">
                <p class="esito" role="status">
                    <b>{{ __('inbox.choice_done') }}</b>
                    @if ($album->secondsToUndo > 0)
                        {{ __('inbox.choice_find') }} <a href="{{ route('chosen') }}">{{ __('inbox.chosen') }}</a>.
                    @else
                        {{ __('inbox.choice_gone') }}
                    @endif
                </p>
                @if ($album->secondsToUndo > 0)
                    <form method="post" action="{{ route('albums.undo', $album->id) }}" data-for-seconds="{{ $album->secondsToUndo }}">
                        @csrf
                        <button type="submit" class="pulsante">{{ __('inbox.undo') }}</button>
                    </form>
                @endif
            </div>
        @else
            <div class="azioni">
                <form method="post" action="{{ route('albums.dismiss', $album->id) }}">
                    @csrf
                    <button type="submit" class="pulsante" aria-describedby="album-{{ $album->id }}">{{ __('inbox.dismiss') }}</button>
                </form>
                <form method="post" action="{{ route('albums.choose', $album->id) }}">
                    @csrf
                    <button type="submit" class="pulsante principale" aria-describedby="album-{{ $album->id }}">{{ __('inbox.choose') }}</button>
                </form>
            </div>
        @endif
    @endif
</article>
