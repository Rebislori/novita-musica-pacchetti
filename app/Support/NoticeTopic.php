<?php

declare(strict_types=1);

namespace App\Support;

/** Chi ha qualcosa da far sapere in cima alla lista: ognuno riscrive solo i suoi avvisi. */
enum NoticeTopic: string
{
    case Playlists = 'playlists';
    case Discography = 'discography';
    case Deletions = 'deletions';
}
