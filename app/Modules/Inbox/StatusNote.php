<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Illuminate\Support\Facades\Lang;

/** Cosa si legge sotto un album di «Scelti», quando c'è qualcosa in più dello stato da dire (S-DOW-28). */
enum StatusNote: string
{
    /** «In attesa»: con quando si ricontrolla. */
    case Unrecognised = 'unrecognised';
    case UnknownToLidarr = 'unknown_to_lidarr';

    /** «In ricerca» dal tocco su «Scarica», finché Lidarr non lo ha. */
    case Undelivered = 'undelivered';

    /** «In ricerca»: con il giorno in cui esce, o le ricerche finite e la prossima, o fino a quando si riprova. */
    case Upcoming = 'upcoming';
    case Searched = 'searched';
    case Refusing = 'refusing';

    /** «In download». */
    case Stalled = 'stalled';

    /** «Non trovato»: perché. */
    case Stopped = 'stopped';
    case Gone = 'gone';
    case Refused = 'refused';
    case Failed = 'failed';

    /** La frase con la sua data. Un rifiuto che si riprova si legge qui solo quando il suo avviso non c'è (`ChosenNotice::isAbout()`). */
    public static function under(Album $album): ?DatedText
    {
        $text = match ($album->note) {
            null => $album->status === AlbumStatus::NotFound ? __('inbox.not_found_note') : '',
            self::Unrecognised => __('inbox.unrecognised_note'),
            self::UnknownToLidarr => __('inbox.unknown_to_lidarr_note'),
            self::Undelivered, self::Refusing => __('inbox.undelivered_note'),
            self::Upcoming => __('inbox.upcoming_note'),
            self::Searched => Lang::choice($album->note_on === null ? 'inbox.searched_note' : 'inbox.searched_again_note', $album->searches, ['total' => Inbox::SEARCHES]),
            self::Stalled => __('inbox.stalled_note'),
            self::Stopped => __('inbox.stopped_note'),
            self::Gone => __('inbox.gone_note'),
            self::Refused => __('inbox.refused_note'),
            self::Failed => __('inbox.failed_note'),
        };

        return $text === '' ? null : new DatedText($text, $album->note_on);
    }
}
