<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

/** L'ordine dei brani in una playlist, con i loro numeri di Plex. */
final class PlaylistOrder
{
    /**
     * In «Novità» lo decide il programma; ciò che ha messo il proprietario va in fondo (S-PLA-04).
     *
     * @param  list<int>  $current
     * @param  list<int>  $ours  nell'ordine del programma
     * @return list<int>
     */
    public static function ours(array $current, array $ours): array
    {
        $ours = array_values(array_intersect($ours, $current));

        return [...$ours, ...array_values(array_diff($current, $ours))];
    }

    /**
     * Nelle altre non si sposta niente: un brano nuovo va in fondo, o accanto a quelli del suo gruppo se ci sono già
     * (S-PLA-04, S-PLA-09, S-PLA-19).
     *
     * @param  list<int>  $current
     * @param  array<int, string>  $ours  nell'ordine del programma, ognuno con il suo gruppo: l'album o l'artista
     * @param  list<int>  $new  quelli appena aggiunti
     * @return list<int>
     */
    public static function inserted(array $current, array $ours, array $new): array
    {
        $order = array_values(array_diff($current, $new));

        foreach (array_intersect(array_keys($ours), $new) as $track) {
            array_splice($order, self::placeFor($track, $order, $ours), 0, [$track]);
        }

        return $order;
    }

    /**
     * @param  list<int>  $current
     * @param  list<int>  $target  gli stessi brani, nell'ordine voluto
     * @return array<int, int|null> i brani da spostare, uno dopo l'altro, e dopo quale: niente vuol dire in cima
     */
    public static function moves(array $current, array $target): array
    {
        $moves = [];

        foreach ($target as $place => $track) {
            if ($current[$place] !== $track) {
                $moves[$track] = $target[$place - 1] ?? null;
                array_splice($current, (int) array_search($track, $current, true), 1);
                array_splice($current, $place, 0, [$track]);
            }
        }

        return $moves;
    }

    /**
     * Dopo l'ultimo del suo gruppo tra quelli che nell'ordine del programma vengono prima; se non ce n'è, davanti al
     * primo che viene dopo.
     *
     * @param  list<int>  $order
     * @param  array<int, string>  $ours
     */
    private static function placeFor(int $track, array $order, array $ours): int
    {
        $places = array_flip($order);
        $there = array_filter($ours, fn (int $other): bool => $other === $track || isset($places[$other]), ARRAY_FILTER_USE_KEY);
        $at = (int) array_search($track, array_keys($there), true);
        $before = array_key_last(array_filter(array_slice($there, 0, $at, true), fn (string $group): bool => $group === $ours[$track]));
        $after = array_keys($there)[$at + 1] ?? null;

        return match (true) {
            $before !== null => $places[$before] + 1,
            $after !== null => $places[$after],
            default => count($order),
        };
    }
}
