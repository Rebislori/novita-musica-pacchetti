<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Illuminate\Support\Str;

/**
 * L'elenco dei generi, parola per parola: «Progressive Death Metal» è un genere
 * perché lo sono le sue parole, «Swedish Metal» e «Doom Records» no. Una parola
 * nuova si aggiunge qui.
 */
final class Genres
{
    /** Un genere anche da sole in mezzo a una frase. */
    private const array CLEAR = [
        'blackgaze', 'crossover', 'crust', 'deathcore', 'deathgrind', 'djent', 'doomgaze', 'goregrind', 'grindcore',
        'grunge', 'mathcore', 'metalcore', 'powerviolence', 'punk', 'screamo', 'shoegaze', 'sludge', 'thrash',
    ];

    /** In mezzo a una frase vogliono dire anche altro («heavy riffs», «the death of»): lì contano solo davanti a una di ENDINGS. */
    private const array VAGUE = [
        'acoustic', 'alternative', 'ambient', 'atmospheric', 'avant', 'avantgarde', 'beat', 'black', 'blackened', 'blues', 'brutal',
        'classical', 'd', 'dark', 'death', 'depressive', 'dissonant', 'doom', 'drone', 'dungeon', 'electronic', 'epic', 'experimental',
        'extreme', 'folk', 'funeral', 'fusion', 'garde', 'glam', 'gothic', 'grind', 'groove', 'hard', 'hardcore', 'heavy', 'industrial',
        'jazz', 'krautrock', 'math', 'medieval', 'melodeath', 'melodic', 'neo', 'neoclassical', 'neofolk', 'noise', 'nu', 'nwobhm',
        'occult', 'pagan', 'post', 'power', 'prog', 'progressive', 'psychedelic', 'slam', 'southern', 'space', 'speed', 'stoner',
        'symphonic', 'synth', 'tech', 'technical', 'traditional', 'viking', 'war',
    ];

    /** Da sola non dice niente: metal lo sono quasi tutti. */
    private const string METAL = 'metal';

    /** Chiudono un genere in mezzo a una frase: «hard rock», «death/doom». */
    private const array ENDINGS = [self::METAL, 'rock', 'doom', 'grind'];

    private const int MAX_TAGS = 2;

    /**
     * Al massimo due etichette, nell'ordine del sito e senza quelle già contenute in un'altra (S-SIT-07).
     *
     * @param  list<string>  $tags
     */
    public static function fromTags(array $tags, AlbumName $album): ?string
    {
        $genres = [];

        foreach ($tags as $tag) {
            if (self::isGenre($tag) && ! $album->isNamed($tag)) {
                $genres[self::words($tag)] ??= $tag;
            }
        }

        $written = array_keys($genres);
        $widest = array_filter($genres, fn (string $words): bool => ! array_any(
            $written, fn (string $other): bool => $other !== $words && str_contains(" {$other} ", " {$words} "),
        ), ARRAY_FILTER_USE_KEY);

        return implode(', ', array_slice($widest, 0, self::MAX_TAGS)) ?: null;
    }

    /** Il primo genere nominato in un testo, per esempio «Death metal» (S-SIT-08). */
    public static function fromText(string $text): ?string
    {
        $clear = implode('|', self::CLEAR);
        $any = implode('|', [...self::CLEAR, ...self::VAGUE]);
        $endings = implode('|', self::ENDINGS);
        $pattern = "#\\b(?:(?:{$any})[\\s/-]+)*(?:(?:{$any})[\\s/-]+(?:{$endings})|{$clear})\\b#iu";

        return preg_match($pattern, $text, $found) === 1 ? Str::ucfirst(Str::lower(Str::squish($found[0]))) : null;
    }

    private static function isGenre(string $tag): bool
    {
        $words = explode(' ', self::words($tag));

        return array_diff($words, self::CLEAR, self::VAGUE, self::ENDINGS) === [] && $words !== [self::METAL];
    }

    /** Le parole di un'etichetta, scritte tutte allo stesso modo: «Post-Black Metal» e «post black metal». */
    private static function words(string $tag): string
    {
        return Str::squish((string) preg_replace('#[/&+-]+#', ' ', Str::lower($tag)));
    }
}
