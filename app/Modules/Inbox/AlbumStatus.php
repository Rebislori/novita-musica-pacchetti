<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

/** Che fine ha fatto un album scelto: gli stati di «Scelti» (S-LIS-13, D-0010). */
enum AlbumStatus: string
{
    case Searching = 'searching';
    case Pending = 'pending';
    case Downloading = 'downloading';
    case Downloaded = 'downloaded';
    case NotFound = 'not_found';

    /** @return list<self> gli stati che si tolgono con lo swipe (S-LIS-15, S-DOW-05) */
    public static function removable(): array
    {
        return [self::Downloaded, self::NotFound, self::Pending];
    }

    public function isRemovable(): bool
    {
        return in_array($this, self::removable(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Searching => __('inbox.searching'),
            self::Pending => __('inbox.pending'),
            self::Downloading => __('inbox.downloading'),
            self::Downloaded => __('inbox.downloaded'),
            self::NotFound => __('inbox.not_found'),
        };
    }
}
