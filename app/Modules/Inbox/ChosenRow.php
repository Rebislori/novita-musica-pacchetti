<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Support\Display;

/** Un album di «Scelti» come si vede: valori già pronti per la pagina (regola 11.5). */
final readonly class ChosenRow
{
    public int $id;

    public string $title;

    public string $artist;

    public string $status;

    /** L'aspetto della lastra dello stato, in public/css/app.css. */
    public string $look;

    /** Sotto la riga, solo se dice qualcosa in più dello stato; con la data del ricontrollo, se c'è. */
    public string $note;

    public string $recheckOn;

    public bool $isRemovable;

    public bool $isRemoved;

    public string $removedNote;

    public function __construct(Album $album)
    {
        $status = $album->status ?? AlbumStatus::Searching;

        $this->id = $album->id;
        $this->title = $album->title;
        $this->artist = $album->artist;
        $this->status = $status->label();
        $this->look = match ($status) {
            AlbumStatus::Downloaded => 'stato scaricato',
            AlbumStatus::NotFound => 'stato non-trovato',
            default => 'stato',
        };
        $this->note = match (true) {
            $status === AlbumStatus::Pending => __('inbox.pending_note'),
            $status === AlbumStatus::NotFound => __('inbox.not_found_note'),
            $album->is_stalled => __('inbox.stalled_note'),
            default => '',
        };
        $this->recheckOn = $album->recheck_on === null ? '' : Display::date($album->recheck_on);
        $this->isRemovable = $status->isRemovable();
        $this->isRemoved = $album->is_removed;
        $this->removedNote = $status === AlbumStatus::Downloaded
            ? __('inbox.removed_downloaded', ['title' => $album->title])
            : __('inbox.removed_not_found', ['title' => $album->title]);
    }
}
