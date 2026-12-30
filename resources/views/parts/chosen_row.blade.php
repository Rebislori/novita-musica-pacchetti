<li data-album>
    @if ($album->isRemoved)
        <div class="tolto" role="status">
            <p>{{ $album->removedNote }}</p>
            <form method="post" action="{{ route('albums.restore', $album->id) }}">
                @csrf
                <button type="submit" class="pulsante">{{ __('inbox.restore') }}</button>
            </form>
        </div>
    @else
        @if ($album->isRemovable)
            <div class="sotto" aria-hidden="true">{{ __('inbox.remove') }}</div>
            <form method="post" action="{{ route('albums.remove', $album->id) }}" data-swipe hidden>@csrf</form>
        @endif
        <div @class(['scelto', 'si-toglie' => $album->isRemovable])>
            <div>
                <h2 class="nome">{{ $album->title }}</h2>
                <p>{{ $album->artist }}</p>
            </div>
            <p class="{{ $album->look }}">{{ $album->status }}</p>
            @if ($album->note !== null)
                <p class="nota">@include('parts.dated_text', ['text' => $album->note])</p>
            @endif
        </div>
    @endif
</li>
