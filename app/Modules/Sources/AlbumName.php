<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use App\Modules\Inbox\Album;
use Illuminate\Support\Str;

/** Artista e titolo, ricavati dal titolo di un articolo (S-SIT-04). */
final readonly class AlbumName
{
    /** Lungo o corto, ma tra due spazi: «Anna-Prova» è un nome solo. */
    private const string DASH = '/\s+[-–—]\s+/u';

    private const string QUOTES = '/^["“”„«](.+)["“”»]$/u';

    /** Così i siti scrivono un album che si chiama come l'artista. */
    private const array SAME_AS_ARTIST = ['self-titled', 'same'];

    public string $artist;

    public string $title;

    public function __construct(string $artist, string $title)
    {
        $title = Str::squish((string) preg_replace(self::QUOTES, '$1', Str::squish($title)));

        $this->artist = Str::squish($artist);
        $this->title = in_array(Str::lower($title), self::SAME_AS_ARTIST, true) ? $this->artist : $title;
    }

    /** @param string $headline il titolo dell'articolo, già senza «Review» in fondo */
    public static function fromHeadline(string $headline): ?self
    {
        $parts = preg_split(self::DASH, $headline, 2) ?: [];

        return count($parts) === 2 ? new self($parts[0], $parts[1]) : null;
    }

    /** Uguale per due articoli sullo stesso album: decide la lista (S-LIS-03). */
    public function key(): string
    {
        return Album::key($this->artist)."\n".Album::key($this->title);
    }

    /** Un'etichetta con il nome dell'artista o dell'album non è un genere (S-SIT-07). */
    public function isNamed(string $tag): bool
    {
        return in_array(Album::key($tag), [Album::key($this->artist), Album::key($this->title)], true);
    }
}
