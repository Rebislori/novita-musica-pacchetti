<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Illuminate\Database\Eloquent\Model;
use Override;

/** La recensione di un sito su un album, una sola per sito (S-LIS-04). */
final class Review extends Model
{
    protected $fillable = ['source', 'url', 'score'];

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['score' => 'float'];
    }
}
