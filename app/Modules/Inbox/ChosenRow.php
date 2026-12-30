<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

/** Un album di «Scelti» come si vede: valori già pronti per la pagina (regola 11.5). */
final readonly class ChosenRow
{
    public int $id;

    public string $title;

    public string $artist;

    public string $status;

    /** L'aspetto della lastra dello stato, in public/css/app.css. */
    public string $look;

    /** Sotto la riga, solo se dice qualcosa in più dello stato (S-DOW-28). */
    public ?DatedText $note;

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
        $this->note = StatusNote::under($album);
        $this->isRemovable = $status->isRemovable();
        $this->isRemoved = $album->is_removed;
        $this->removedNote = __('inbox.removed', ['title' => $album->title]).' '.match ($status) {
            AlbumStatus::Downloaded => __('inbox.removed_downloaded'),
            AlbumStatus::Pending => __('inbox.removed_pending'),
            default => __('inbox.removed_not_found'),
        };
    }
}
